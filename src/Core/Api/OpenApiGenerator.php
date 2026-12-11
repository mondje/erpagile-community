<?php

declare(strict_types=1);

namespace App\Core\Api;

use App\Core\Crud\ResourceController;
use App\Core\Webhook\WebhookEvents;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;

/**
 * OpenAPI 3.1 description of the ERP API, built from the routes of this
 * installation (modules present on disk), so it always matches the server.
 * Resources of the engine (ResourceController) get their list parameters
 * (search, sort, filters) and a schema read from the Doctrine mapping.
 */
final class OpenApiGenerator
{
    /** Paths never documented: internal, or not usable with an API key. */
    private const HIDDEN = ['#^/api/(login|token)#', '#^/api/system/(api-keys|webhooks|maintenance|schedule)#', '#^/api/me/(2fa|photo)#', '#^/api/docs#', '#^/api/doc$#'];

    private const TYPES = [
        'integer' => ['type' => 'integer'], 'smallint' => ['type' => 'integer'], 'bigint' => ['type' => 'integer'],
        'decimal' => ['type' => 'string', 'format' => 'decimal'], 'float' => ['type' => 'number'],
        'boolean' => ['type' => 'boolean'], 'json' => ['type' => 'object'], 'simple_array' => ['type' => 'array', 'items' => ['type' => 'string']],
        'date' => ['type' => 'string', 'format' => 'date'], 'date_immutable' => ['type' => 'string', 'format' => 'date'],
        'datetime' => ['type' => 'string', 'format' => 'date-time'], 'datetime_immutable' => ['type' => 'string', 'format' => 'date-time'],
        'datetimetz_immutable' => ['type' => 'string', 'format' => 'date-time'], 'time' => ['type' => 'string', 'format' => 'time'],
        'time_immutable' => ['type' => 'string', 'format' => 'time'], 'guid' => ['type' => 'string', 'format' => 'uuid'], 'uuid' => ['type' => 'string', 'format' => 'uuid'],
    ];

    /** @var list<string> */
    private array $moduleCodes = [];

    public function __construct(
        private readonly RouterInterface $router,
        private readonly EntityManagerInterface $em,
        private readonly WebhookEvents $events,
    ) {
    }

    /**
     * @param list<string>|null $modules installed module codes (null = every module)
     *
     * @return array<string, mixed>
     */
    public function generate(string $serverUrl, string $version, ?array $modules = null): array
    {
        $paths = [];
        $schemas = [];
        $tags = [];
        $this->moduleCodes = array_map(static fn (array $r) => (string) $r['code'], $this->em->getConnection()->fetchAllAssociative('SELECT code FROM modules'));
        foreach ($this->router->getRouteCollection() as $name => $route) {
            $path = $route->getPath();
            if (!str_starts_with($path, '/api/') || $this->hidden($path)) {
                continue;
            }
            $tag = $this->tag($path);
            if (null !== $modules && !$this->isCore($tag) && !in_array($tag, $modules, true)) {
                continue;
            }
            $methods = array_diff($route->getMethods() ?: ['GET'], ['HEAD', 'OPTIONS']);
            // Engine routes accept POST as an alias of PUT on update: document the main verbs only.
            if (count($methods) > 1 && in_array('PUT', $methods, true)) {
                $methods = array_diff($methods, ['POST']);
            }
            [$class, $action] = $this->controller($route);
            $resource = null !== $class && is_subclass_of($class, ResourceController::class) ? $class : null;
            $schemaRef = $resource ? $this->schema($resource, $schemas) : null;
            foreach ($methods as $method) {
                $operation = [
                    'operationId' => $name.(count($methods) > 1 ? '_'.strtolower($method) : ''),
                    'tags' => [$tag],
                    'summary' => $this->summary((string) $name),
                ];
                $parameters = $this->pathParameters($route);
                if ('GET' === $method && 'list' === $action && $resource) {
                    $parameters = [...$parameters, ...$this->listParameters($resource)];
                }
                if ([] !== $parameters) {
                    $operation['parameters'] = $parameters;
                }
                if (in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
                    $operation['requestBody'] = ['required' => false, 'content' => ['application/json' => ['schema' => $schemaRef && in_array($action, ['create', 'update'], true) ? ['$ref' => $schemaRef] : ['type' => 'object']]]];
                }
                $operation['responses'] = $this->responses($method, $action, $schemaRef);
                $paths[$path][strtolower($method)] = $operation;
            }
            $tags[$tag] = true;
        }
        ksort($paths);
        ksort($tags);
        ksort($schemas);

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'ERP Agile API',
                'version' => $version,
                'description' => "REST API of this ERP Agile installation.\n\n"
                    .'**Authentication.** Send an API key (Administration › Intégrations) in the `X-Api-Key` header. The key acts with the rights of the user it was created for; a read-only key only reads. '
                    ."A browser session token (`Authorization: Bearer …`) is accepted too.\n\n"
                    ."**Company.** Records belong to a company: choose it with the `X-Company-ID` header (default: the user's default company).\n\n"
                    ."**Lists.** `?page=` and `?limit=` (200 at most); answer `{data, meta: {total, page, limit, pages}}`.\n\n"
                    ."**Errors.** 400 `{title, violations: {field: [messages]}}`, 401 (key), 402 (licence), 403 (rights), 404, 409 (record in use), 422 (`{error}`: action refused), 429 (more than the allowed requests per minute; see `X-RateLimit-*` and `Retry-After`).\n\n"
                    .'**Webhooks.** See the `webhooks` section: each event is posted as JSON, signed with HMAC-SHA256 in `X-ERPAgile-Signature: t=<unix time>,v1=<hex>` over `<t>.<raw body>` with the secret of the webhook.',
            ],
            'servers' => [['url' => rtrim($serverUrl, '/')]],
            'security' => [['apiKey' => []], ['bearer' => []]],
            'tags' => array_map(static fn (string $t) => ['name' => $t], array_keys($tags)),
            'paths' => $paths,
            'webhooks' => $this->webhooks($modules),
            'components' => [
                'securitySchemes' => [
                    'apiKey' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-Api-Key'],
                    'bearer' => ['type' => 'http', 'scheme' => 'bearer', 'bearerFormat' => 'JWT'],
                ],
                'parameters' => [
                    'CompanyId' => ['name' => 'X-Company-ID', 'in' => 'header', 'required' => false, 'schema' => ['type' => 'string', 'format' => 'uuid'], 'description' => 'Active company.'],
                ],
                'schemas' => $schemas + [
                    'Error' => ['type' => 'object', 'properties' => ['error' => ['type' => 'string'], 'title' => ['type' => 'string'], 'violations' => ['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]]]],
                    'Meta' => ['type' => 'object', 'properties' => ['total' => ['type' => 'integer'], 'page' => ['type' => 'integer'], 'limit' => ['type' => 'integer'], 'pages' => ['type' => 'integer']]],
                    'WebhookEvent' => ['type' => 'object', 'required' => ['id', 'event', 'createdAt', 'company', 'data'], 'properties' => [
                        'id' => ['type' => 'string', 'format' => 'uuid', 'description' => 'Delivery id (also in X-ERPAgile-Delivery): ignore a repeated one.'],
                        'event' => ['type' => 'string', 'example' => 'crm.customer.created'],
                        'createdAt' => ['type' => 'string', 'format' => 'date-time'],
                        'company' => ['type' => 'object', 'properties' => ['id' => ['type' => 'string', 'format' => 'uuid']]],
                        'data' => ['type' => 'object', 'properties' => [
                            'object' => ['type' => 'object', 'properties' => ['type' => ['type' => 'string'], 'id' => ['type' => 'string'], 'label' => ['type' => 'string']]],
                            'changes' => ['type' => 'object', 'description' => 'Changed fields: name => [before, after] (updates only).'],
                        ]],
                    ]],
                ],
            ],
        ];
    }

    private function hidden(string $path): bool
    {
        foreach (self::HIDDEN as $pattern) {
            if (preg_match($pattern, $path)) {
                return true;
            }
        }

        return false;
    }

    /** First path segment after /api/ (a module code, or a core area). */
    private function tag(string $path): string
    {
        $segment = explode('/', substr($path, 5))[0] ?: 'core';

        return str_replace('-', '_', $segment);
    }

    private function isCore(string $tag): bool
    {
        return !in_array($tag, $this->moduleCodes, true);
    }

    /** @return array{0: class-string|null, 1: string} */
    private function controller(Route $route): array
    {
        $controller = (string) $route->getDefault('_controller');
        if (!str_contains($controller, '::')) {
            return [null, ''];
        }
        [$class, $method] = explode('::', $controller, 2);

        return [class_exists($class) ? $class : null, $method];
    }

    private function summary(string $name): string
    {
        $words = preg_replace('/^(app_|api_)/', '', $name) ?? $name;

        return ucfirst(str_replace('_', ' ', $words));
    }

    /** @return list<array<string, mixed>> */
    private function pathParameters(Route $route): array
    {
        $out = [['$ref' => '#/components/parameters/CompanyId']];
        $compiled = $route->compile();
        foreach ($compiled->getPathVariables() as $variable) {
            $requirement = $route->getRequirement($variable);
            $schema = ['type' => 'string'];
            if (null !== $requirement && str_contains($requirement, '[0-9a-fA-F]{8}')) {
                $schema['format'] = 'uuid';
            }
            $out[] = ['name' => $variable, 'in' => 'path', 'required' => true, 'schema' => $schema];
        }

        return $out;
    }

    /**
     * @param class-string $resource
     *
     * @return list<array<string, mixed>>
     */
    private function listParameters(string $resource): array
    {
        $call = static fn (string $hook) => (new \ReflectionMethod($resource, $hook))->invoke(null);
        $out = [
            ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'default' => 1]],
            ['name' => 'limit', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 10]],
        ];
        $search = $call('searchFields');
        if ([] !== $search) {
            $out[] = ['name' => 'q', 'in' => 'query', 'description' => 'Search in: '.implode(', ', $search), 'schema' => ['type' => 'string']];
        }
        $out[] = ['name' => 'sort', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => array_values(array_unique($call('sortFields')))]];
        $out[] = ['name' => 'direction', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['asc', 'desc']]];
        foreach ($call('filters') as $param => $definition) {
            $op = $definition[1] ?? 'eq';
            $out[] = ['name' => (string) $param, 'in' => 'query', 'description' => sprintf('Filter on %s (%s)', $definition[0], $op), 'schema' => ['type' => 'string'] + ('ref' === $op ? ['format' => 'uuid'] : [])];
        }

        return $out;
    }

    /**
     * Schema of the entity of an engine resource, from its Doctrine mapping.
     *
     * @param class-string                        $resource
     * @param array<string, array<string, mixed>> $schemas
     */
    private function schema(string $resource, array &$schemas): ?string
    {
        try {
            /** @var class-string $entity */
            $entity = (new \ReflectionMethod($resource, 'entityClass'))->invoke(null);
            $meta = $this->em->getClassMetadata($entity);
        } catch (\Throwable) {
            return null;
        }
        $key = (WebhookEvents::type($entity) ?? (new \ReflectionClass($entity))->getShortName());
        $key = str_replace(' ', '', ucwords(str_replace(['.', '_'], ' ', $key)));
        if (!isset($schemas[$key])) {
            $schemas[$key] = $this->entitySchema($meta);
        }

        return '#/components/schemas/'.$key;
    }

    /**
     * @param ClassMetadata<object> $meta
     *
     * @return array<string, mixed>
     */
    private function entitySchema(ClassMetadata $meta): array
    {
        $properties = [];
        foreach ($meta->getFieldNames() as $field) {
            if (in_array($field, ['password', 'secret', 'totpSecret', 'tokenHash'], true)) {
                continue;
            }
            $mapping = $meta->getFieldMapping($field);
            $type = (string) $mapping->type;
            $schema = self::TYPES[$type] ?? ['type' => 'string'];
            if (null !== $mapping->length && 'string' === $schema['type']) {
                $schema['maxLength'] = $mapping->length;
            }
            if ($mapping->nullable) {
                $schema['type'] = [$schema['type'], 'null'];
            }
            if (in_array($field, ['id', 'createdAt', 'updatedAt'], true)) {
                $schema['readOnly'] = true;
            }
            $properties[$field] = $schema;
        }
        foreach (array_keys($meta->getAssociationMappings()) as $field) {
            if ($meta->isSingleValuedAssociation($field)) {
                $properties[$field.'Id'] = ['type' => ['string', 'null'], 'format' => 'uuid', 'description' => 'Id of the related '.$field.' (writing); read as an object `'.$field.'`.'];
            }
        }

        return ['type' => 'object', 'properties' => $properties];
    }

    /** @return array<string, mixed> */
    private function responses(string $method, string $action, ?string $schemaRef): array
    {
        $error = ['description' => 'Error', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]]];
        $ok = ['type' => 'object'];
        if ($schemaRef && 'list' === $action) {
            $ok = ['type' => 'object', 'properties' => ['data' => ['type' => 'array', 'items' => ['$ref' => $schemaRef]], 'meta' => ['$ref' => '#/components/schemas/Meta']]];
        } elseif ($schemaRef && in_array($action, ['read', 'create', 'update'], true)) {
            $ok = ['$ref' => $schemaRef];
        }
        $code = 'POST' === $method && 'create' === $action ? '201' : ('DELETE' === $method ? '204' : '200');
        $out = [$code => 'DELETE' === $method ? ['description' => 'Deleted'] : ['description' => 'Success', 'content' => ['application/json' => ['schema' => $ok]]]];
        foreach (['400', '401', '403', '404', '422', '429'] as $status) {
            $out[$status] = $error;
        }

        return $out;
    }

    /**
     * @param list<string>|null $modules
     *
     * @return array<string, mixed>
     */
    private function webhooks(?array $modules): array
    {
        $out = [];
        $names = [WebhookEvents::PING];
        foreach ($this->events->catalog() as $module => $events) {
            if (null === $modules || in_array($module, $modules, true)) {
                $names = [...$names, ...$events];
            }
        }
        foreach ($names as $event) {
            $out[$event] = ['post' => [
                'summary' => $event,
                'parameters' => [
                    ['name' => 'X-ERPAgile-Event', 'in' => 'header', 'required' => true, 'schema' => ['type' => 'string', 'const' => $event]],
                    ['name' => 'X-ERPAgile-Delivery', 'in' => 'header', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uuid']],
                    ['name' => 'X-ERPAgile-Signature', 'in' => 'header', 'required' => true, 'schema' => ['type' => 'string'], 'example' => 't=1765400000,v1=5f2c…'],
                ],
                'requestBody' => ['content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/WebhookEvent']]]],
                'responses' => ['2XX' => ['description' => 'Received. Any other answer (or none within 10 s) is retried: 1 min, 5 min, 30 min, 2 h, 6 h, 12 h, 24 h.']],
            ]];
        }

        return $out;
    }
}
