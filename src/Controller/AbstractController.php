<?php

namespace App\Controller;

use App\Core\Crud\SchemaGuard;
use App\Entity\Company;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController as BaseAbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @author Cedrick Oka Baidai <cedric.baidai@veone.net>
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class AbstractController extends BaseAbstractController
{
    public static function getSubscribedServices(): array
    {
        return [
            ...parent::getSubscribedServices(),
            'logger' => '?'.LoggerInterface::class,
            'validator' => '?'.ValidatorInterface::class,
            'doctrine' => '?'.\Doctrine\Persistence\ManagerRegistry::class,
            'translator' => '?'.TranslatorInterface::class,
        ];
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    protected function getTranslator(): TranslatorInterface
    {
        return $this->container->get('translator');
    }

    /**
     * Champs de date à convertir, en plus de ceux que la réflexion détecte.
     *
     * Cette liste n'était plus nécessaire depuis que edit() lit le type attendu
     * par le setter : elle ne sert qu'aux cas qu'aucun type ne révèle. Elle
     * contenait 'birthDate' seul, et aucun contrôleur ne la surchargeait — si
     * bien que toute autre date arrivant en chaîne faisait échouer l'écriture.
     *
     * @return list<string>
     */
    protected static function getDateTimeFields(): array
    {
        return [];
    }

    protected static function getExcludedFields(): array
    {
        return [];
    }

    protected function edit(object $object, array $requestContent): object
    {
        $requestContent = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $requestContent);

        $propertyAccessor = PropertyAccess::createPropertyAccessorBuilder()
                                        ->enableExceptionOnInvalidIndex()
                                        ->enableMagicCall()
                                        ->getPropertyAccessor();

        foreach ($requestContent as $propertyPath => $content) {
            if (in_array($propertyPath, static::getExcludedFields())) {
                continue;
            }

            if (!$propertyAccessor->isWritable($object, $propertyPath)) {
                continue;
            }

            $propertyAccessor->setValue($object, $propertyPath, $this->coerce($object, $propertyPath, $content));
        }

        return $object;
    }

    /**
     * Convertit une valeur JSON vers le type que la propriété attend.
     *
     * Le corps d'une requête ne transporte que des types JSON : une date et une
     * énumération y arrivent en chaîne. Les affecter telles quelles à une
     * propriété typée \DateTimeImmutable ou BackedEnum lève « Expected argument
     * of type … , string given » — une 500 sur une saisie parfaitement valide.
     *
     * La conversion s'appuie sur le type déclaré plutôt que sur une liste de
     * noms de champs : la liste précédente ne contenait que 'birthDate' et
     * n'était surchargée nulle part, si bien que chaque date ou énumération d'une
     * nouvelle ressource reproduisait le même défaut. On lit le type du setter,
     * qui est ce que PropertyAccess appellera, et à défaut celui de la propriété.
     */
    private function coerce(object $object, string $propertyPath, mixed $content): mixed
    {
        if (null === $content || is_object($content)) {
            return $content;
        }

        $target = $this->expectedType($object, $propertyPath);

        if (null === $target) {
            // Repli sur la liste explicite, pour un champ dont le type ne dit rien.
            if (is_string($content) && in_array($propertyPath, static::getDateTimeFields(), true)) {
                return $this->toDate(\DateTime::class, $propertyPath, $content);
            }

            return $content;
        }

        if (is_a($target, \DateTimeInterface::class, true)) {
            return is_string($content) ? $this->toDate($target, $propertyPath, $content) : $content;
        }

        if (is_a($target, \BackedEnum::class, true)) {
            $case = $target::tryFrom(is_int($content) ? $content : (string) $content);

            if (null === $case) {
                throw new BadRequestHttpException(sprintf('Valeur "%s" invalide pour "%s". Valeurs admises : %s.', is_scalar($content) ? (string) $content : gettype($content), $propertyPath, implode(', ', array_map(static fn ($c) => (string) $c->value, $target::cases()))));
            }

            return $case;
        }

        return $content;
    }

    /**
     * Type attendu pour une propriété : celui du premier paramètre de son setter,
     * sinon celui de la propriété elle-même. Null quand aucun type n'est déclaré,
     * ou quand il en admet plusieurs — deviner y serait plus risqué que passer.
     *
     * @return class-string|null
     */
    private function expectedType(object $object, string $propertyPath): ?string
    {
        // Un chemin composé ('contact.email') ne désigne pas une propriété simple.
        if (str_contains($propertyPath, '.')) {
            return null;
        }

        $reflection = new \ReflectionClass($object);
        $setter = 'set'.ucfirst($propertyPath);

        $type = null;

        if ($reflection->hasMethod($setter)) {
            $parameters = $reflection->getMethod($setter)->getParameters();
            $type = isset($parameters[0]) ? $parameters[0]->getType() : null;
        }

        if (!$type instanceof \ReflectionNamedType && $reflection->hasProperty($propertyPath)) {
            $type = $reflection->getProperty($propertyPath)->getType();
        }

        if (!$type instanceof \ReflectionNamedType || $type->isBuiltin()) {
            return null;
        }

        /** @var class-string $name */
        $name = $type->getName();

        return $name;
    }

    /**
     * @param class-string $class
     */
    private function toDate(string $class, string $propertyPath, string $value): \DateTimeInterface
    {
        try {
            // DateTimeImmutable et DateTime partagent ce constructeur ; une
            // interface ou une classe abstraite retombe sur l'immuable, qui est
            // le choix sûr côté domaine.
            $concrete = (\DateTimeInterface::class === $class || !class_exists($class))
                ? \DateTimeImmutable::class
                : $class;

            return new $concrete($value);
        } catch (\Exception $e) {
            throw new BadRequestHttpException(sprintf('Format de date invalide pour "%s" : %s', $propertyPath, $value), $e);
        }
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    protected function validate($data, ?Constraint $constraint = null, array $groups = []): ?Response
    {
        $errors = $this->container->get('validator')->validate($data, $constraint, $groups);

        $errorMessages = [];
        /** @var ConstraintViolationInterface $error */
        foreach ($errors as $error) {
            $errorMessages[$error->getPropertyPath()][] = $error->getMessage();
        }

        // Contraintes de la base (longueur, champ ou relation obligatoire) : un
        // message par champ plutôt qu'une erreur SQL au moment de l'écriture.
        if (is_object($data) && $this->container->has('doctrine')) {
            foreach (SchemaGuard::violations($this->container->get('doctrine')->getManager(), $data) as $field => $messages) {
                if (isset($errorMessages[$field])) {
                    continue;
                }
                foreach ($messages as [$message, $parameters]) {
                    $errorMessages[$field][] = $this->getTranslator()->trans($message, $parameters, 'validators');
                }
            }
        }

        if ([] === $errorMessages) {
            return null;
        }

        return $this->json([
            'title' => $this->getTranslator()->trans('http_error.bad_request', [], 'errors'),
            'violations' => $errorMessages,
        ], status: 400);
    }

    protected function json($data, int $status = 200, array $headers = [], array $context = []): JsonResponse
    {
        return parent::json(
            $data,
            $status,
            $headers,
            [
                // By default, we use 'details' if no group is specified in the context.
                // If groups are passed via $context, they will take precedence.
                AbstractNormalizer::GROUPS => $context[AbstractNormalizer::GROUPS] ?? ['details'],
                AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
                AbstractObjectNormalizer::ENABLE_MAX_DEPTH => true,
                AbstractObjectNormalizer::PRESERVE_EMPTY_OBJECTS => true,
                ...$context,
            ]
        );
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    protected function logErr(\Throwable $error, array $context = []): void
    {
        $this->container->get('logger')->error(
            sprintf(
                '%s: %s (uncaught exception) at %s line %s',
                get_class($error),
                $error->getMessage(),
                $error->getFile(),
                $error->getLine()
            ),
            $context
        );
    }

    /**
     * Safely print_r variables to avoid memory exhaustion from large objects.
     */
    protected function safePrint_r($variable): string
    {
        // Handle null
        if (null === $variable) {
            return 'NULL';
        }

        // Handle booleans
        if (is_bool($variable)) {
            return $variable ? 'true' : 'false';
        }

        // Handle integers and floats
        if (is_int($variable) || is_float($variable)) {
            return (string) $variable;
        }

        // Handle strings
        if (is_string($variable)) {
            // Limit string length to prevent huge outputs
            if (strlen($variable) > 500) {
                return substr($variable, 0, 500).'... [TRUNCATED]';
            }

            return $variable;
        }

        // Handle arrays - limit depth and size
        if (is_array($variable)) {
            return $this->safePrint_r_array($variable, 0);
        }

        // Handle objects - convert to limited array representation
        if (is_object($variable)) {
            try {
                // Try to get object properties
                $props = [];
                $count = 0;
                foreach ($variable as $key => $value) {
                    // Limit number of properties shown
                    if ($count >= 20) {
                        $props['...'] = '[SHOWING FIRST 20 PROPERTIES ONLY]';
                        break;
                    }
                    $props[$key] = $this->safePrint_r($value);
                    ++$count;
                }

                return 'Object('.get_class($variable).'): '.print_r($props, true);
            } catch (\Throwable $e) {
                // Fallback if object iteration fails
                return 'Object('.get_class($variable).'): [UNABLE TO PRINT PROPERTIES]';
            }
        }

        // Fallback for other types
        return print_r($variable, true);
    }

    /**
     * Helper method to safely print_r variables with depth limiting.
     */
    protected function safePrint_r_array($variable, int $depth): string
    {
        // Limit depth to prevent infinite recursion
        if ($depth > 5) {
            return '[MAX DEPTH REACHED]';
        }

        // Handle null
        if (null === $variable) {
            return 'NULL';
        }

        // Handle booleans
        if (is_bool($variable)) {
            return $variable ? 'true' : 'false';
        }

        // Handle integers and floats
        if (is_int($variable) || is_float($variable)) {
            return (string) $variable;
        }

        // Handle strings
        if (is_string($variable)) {
            // Limit string length to prevent huge outputs
            if (strlen($variable) > 500) {
                return substr($variable, 0, 500).'... [TRUNCATED]';
            }

            return $variable;
        }

        // Handle arrays - limit depth and size
        if (is_array($variable)) {
            // Limit total elements
            if (count($variable) > 50) {
                $limitedArray = array_slice($variable, 0, 50, true);
                $limitedArray['...'] = '[SHOWING FIRST 50 ELEMENTS ONLY]';
                $variable = $limitedArray;
            }

            $result = [];
            foreach ($variable as $key => $value) {
                $keyStr = $this->safePrint_r($key);
                if (is_array($value) || is_object($value)) {
                    $valueStr = $this->safePrint_r_array($value, $depth + 1);
                } else {
                    $valueStr = $this->safePrint_r($value);
                }
                $result[] = $keyStr.' => '.$valueStr;
            }

            return 'array('.implode(', ', $result).')';
        }

        // Handle objects - convert to limited array representation
        if (is_object($variable)) {
            try {
                // Try to get object properties
                $props = [];
                $count = 0;
                foreach ($variable as $key => $value) {
                    // Limit number of properties shown
                    if ($count >= 20) {
                        $props['...'] = '[SHOWING FIRST 20 PROPERTIES ONLY]';
                        break;
                    }
                    $props[$key] = $this->safePrint_r($value);
                    ++$count;
                }

                return 'Object('.get_class($variable).'): '.print_r($props, true);
            } catch (\Throwable $e) {
                // Fallback if object iteration fails
                return 'Object('.get_class($variable).'): [UNABLE TO PRINT PROPERTIES]';
            }
        }

        // Fallback for other types
        return print_r($variable, true);
    }

    protected function snakeCaseToPascalCase($input): string
    {
        return ucfirst(str_replace(search: ' ', replace: '', subject: ucwords(str_replace(search: '_', replace: ' ', subject: $input))));
    }

    protected function getPaginationParams(Request $request, int $maxLimit = 100): array
    {
        $page = max(1, (int) $request->query->get('page', 1));
        $limit = min(max(1, (int) $request->query->get('limit', 10)), $maxLimit);
        $offset = ($page - 1) * $limit;

        return compact('page', 'limit', 'offset');
    }

    /**
     * factory methods to get paginated data with or without company context.
     */
    protected function getCompanyOrThrow(): Company
    {
        $user = $this->getUserOrThrow();
        $company = $user->getDefaultCompany();

        if (!$company) {
            throw $this->createAccessDeniedException($this->getTranslator()->trans('http_error.forbidden', ['%id%' => 'null'], 'errors'));
        }

        return $company;
    }

    /**
     * Société active si elle est déterminable, null sinon (jamais d'exception) :
     * pour les lectures qui s'adaptent au pays de la société sans l'exiger.
     */
    protected function currentCompany(Request $request, EntityManagerInterface $em): ?Company
    {
        try {
            return $this->resolveCompanyOrThrow($request, $em);
        } catch (\Throwable) {
            $user = $this->getUser();

            return $user instanceof User ? $user->getDefaultCompany() : null;
        }
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     */
    protected function resolveCompanyOrThrow(Request $request, EntityManagerInterface $em): Company
    {
        $user = $this->getUserOrThrow();

        $payload = [];
        if ('json' === $request->getContentTypeFormat()) {
            $decoded = json_decode($request->getContent(), associative: true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }

        $companyId =
            $payload['companyId'] ??
            $payload['company_id'] ??
            $request->headers->get(key: 'X-Company-ID') ??
            $request->query->get(key: 'companyId') ??
            $request->query->get(key: 'company_id') ??
            $request->attributes->get(key: 'companyId') ??
            $request->attributes->get(key: 'company_id');

        // Repli sur la société par défaut de l'utilisateur : une requête de lecture
        // simple (GET /api/quotes) ne transporte ni payload ni paramètre de société,
        // et échouerait en 400 alors que le contexte est déterminable côté serveur.
        if (!$companyId) {
            $defaultCompany = $user->getDefaultCompany();

            if ($defaultCompany instanceof Company) {
                return $defaultCompany;
            }

            throw new BadRequestHttpException($this->getTranslator()->trans('http_error.company_required', [], 'errors'));
        }

        if (!Uuid::isValid($companyId)) {
            throw new BadRequestHttpException($this->getTranslator()->trans('company.format.invalid', [], 'validators'));
        }

        $company = $em->getRepository(Company::class)->find($companyId);

        if (!$company) {
            throw new NotFoundHttpException($this->getTranslator()->trans('http_error.company_not_found', ['%id%' => $companyId], 'errors'));
        }

        if ($user->isAdmin()) {
            return $company;
        }

        if (!$user->isAuthorizedForCompany($company)) {
            throw new AccessDeniedHttpException($this->getTranslator()->trans('http_error.access_denied_company', [], 'errors'));
        }

        return $company;
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    protected function getUserOrThrow(): User
    {
        $user = $this->getUser();
        /*
         * check if the user is authenticated and is an instance of User entity.
         */
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException($this->getTranslator()->trans('http_error.unauthorized', [], 'errors'));
        }

        return $user;
    }

    protected function jsonPaginated(array $data, int $total, int $page, int $limit, array $context = [], array $extraData = []): JsonResponse
    {
        $payload = array_merge([
            'data' => $data,
            'meta' => [
                'total' => $total,
                'page' => $page,
                'limit' => $limit,
                'pages' => (int) ceil(num: $total / $limit),
            ],
        ], $extraData);

        return $this->json($payload, 200, [], $context);
    }

    /**
     * Retrieves a paginated list of entities based on criteria.
     */
    protected function listEntities(Request $request, EntityManagerInterface $em, string $entityClass, array $criteria = [], array $orderBy = ['id' => 'DESC'], array $serializationGroups = ['summary']): JsonResponse
    {
        ['page' => $page, 'limit' => $limit, 'offset' => $offset] = $this->getPaginationParams($request);

        $repository = $em->getRepository($entityClass);
        $items = $repository->findBy($criteria, $orderBy, $limit, $offset);
        $total = $repository->count($criteria);

        return $this->jsonPaginated($items, $total, $page, $limit, ['groups' => $serializationGroups]);
    }

    /**
     * Retrieves a paginated list of entities filtered by company.
     *
     * @throws \Throwable
     */
    protected function listEntitiesByCompany(Request $request, EntityManagerInterface $em, string $entityClass, array $extraCriteria = [], string $companyField = 'company', array $orderBy = ['id' => 'DESC'], array $serializationGroups = ['details']): JsonResponse
    {
        ['page' => $page, 'limit' => $limit, 'offset' => $offset] = $this->getPaginationParams($request);

        $user = $this->getUserOrThrow();

        $company = null;
        try {
            $company = $this->resolveCompanyOrThrow($request, $em);
        } catch (\Throwable $e) {
            if (!$user->isAdmin()) {
                throw $e;
            }
        }

        if ($user->isAdmin() && !$company) {
            $criteria = $extraCriteria;
        } elseif ($user->isAdmin() && $company) {
            $criteria = array_merge([$companyField => $company], $extraCriteria);
        } else {
            $criteria = array_merge([$companyField => $company], $extraCriteria);
        }

        $repository = $em->getRepository($entityClass);

        // Try to use findBy first
        try {
            $items = $repository->findBy($criteria, $orderBy, $limit, $offset);

            // Get total count when using findBy
            $countQb = $repository->createQueryBuilder('e');

            // Add company condition
            if ($company) {
                $countQb->andWhere("e.$companyField = :company")
                       ->setParameter('company', $company);
            }

            // Add extra criteria
            foreach ($extraCriteria as $field => $value) {
                $countQb->andWhere("e.$field = :$field")
                       ->setParameter("$field", $value);
            }

            $countQuery = $countQb->select('COUNT(e.id)')->getQuery();
            $total = $countQuery->getSingleScalarResult();
        } catch (\Exception $e) {
            error_log('ERROR: findBy failed: '.$e->getMessage());
            error_log('ERROR: Falling back to query builder');

            // Fallback to query builder if findBy fails
            $qb = $repository->createQueryBuilder('e');

            // Add company condition
            if ($company) {
                $qb->andWhere("e.$companyField = :company")
                   ->setParameter('company', $company);
            }

            // Add extra criteria
            foreach ($extraCriteria as $field => $value) {
                $qb->andWhere("e.$field = :$field")
                   ->setParameter("$field", $value);
            }

            // Add ordering
            foreach ($orderBy as $field => $direction) {
                $qb->addOrderBy("e.$field", $direction);
            }

            // Get total count
            $countQb = clone $qb;
            $countQuery = $countQb->select('COUNT(e.id)')->getQuery();
            $total = $countQuery->getSingleScalarResult();

            // Get items
            $items = $qb->setFirstResult($offset)
                       ->setMaxResults($limit)
                       ->getQuery()
                       ->getResult();
        }

        return $this->jsonPaginated($items, $total, $page, $limit, ['groups' => $serializationGroups]);
    }

    /**
     * Retrieves an entity by its ID and throws a 404 if not found.
     * This method can be used for 'show' or 'read' actions.
     *
     * @template T of object
     *
     * @param class-string<T> $entityClass
     * @param string          $id          The ID of the entity to search for (must be a UUID if used for the ID)
     *
     * @return T
     *
     * @throws NotFoundHttpException|\ReflectionException if the entity is not found
     */
    protected function getEntityOr404(EntityManagerInterface $em, string $entityClass, string $id): object
    {
        $repository = $em->getRepository($entityClass);
        $entity = $repository->find($id);

        if (!$entity) {
            // sprintf() n'accepte pas d'arguments nommés pour son variadique
            // ...$values : les nommer déclenchait une ArgumentCountError, et toute
            // ressource introuvable répondait 500 au lieu de 404.
            throw $this->createNotFoundException(sprintf('%s with ID "%s" not found.', (new \ReflectionClass($entityClass))->getShortName(), $id));
        }

        return $entity;
    }

    /**
     * Retrieves an entity by its ID, ensures it belongs to the resolved company,
     * and throws a 404 if not found or a 403 if not authorized.
     * This method assumes the entity has a getCompany() method.
     *
     * @template T of object
     *
     * @param class-string<T> $entityClass the fully qualified class name of the entity
     * @param string          $id          the ID of the entity to search for (must be a UUID if used for the ID)
     * @param Request         $request     the current HTTP request
     *
     * @return T
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    protected function getEntityOr404AndCheckCompany(EntityManagerInterface $em, string $entityClass, string $id, Request $request): object
    {
        $entity = $this->getEntityOr404($em, $entityClass, $id);

        if (!method_exists($entity, method: 'getCompany')) {
            throw new \BadMethodCallException(sprintf('Entity "%s" must have a "getCompany()" method to use getEntityOr404AndCheckCompany.', $entityClass));
        }

        $company = $this->resolveCompanyOrThrow($request, $em);

        if ($entity->getCompany()?->getId() !== $company->getId()) {
            throw $this->createAccessDeniedException($this->getTranslator()->trans('http_error.forbidden', ['%id%' => $id], 'errors'));
        }

        return $entity;
    }

    /**
     * Résout un identifiant reçu dans une charge utile, en restant dans la société.
     *
     * Cloisonner l'enregistrement ne suffit pas si les identifiants qu'on lui
     * passe ne le sont pas : un devis créé chez soi mais pointant vers le client
     * d'une autre société en exposerait le nom, l'adresse et l'email sur sa
     * propre fiche. La porte était fermée, la fenêtre restait ouverte.
     *
     * Les entités sans société — un utilisateur, qui en a plusieurs — passent
     * sans contrôle ici ; leur propre autorisation se joue ailleurs.
     *
     * @template T of object
     *
     * @param class-string<T> $entityClass
     *
     * @return T
     */
    protected function referencedEntityOrThrow(
        EntityManagerInterface $em,
        string $entityClass,
        string $id,
        Request $request,
    ): object {
        $entity = $this->getEntityOr404($em, $entityClass, $id);

        if (!method_exists($entity, 'getCompany')) {
            return $entity;
        }

        $company = $this->resolveCompanyOrThrow($request, $em);

        if ($entity->getCompany()?->getId() !== $company->getId()) {
            throw $this->createAccessDeniedException($this->getTranslator()->trans('http_error.forbidden', ['%id%' => $id], 'errors'));
        }

        return $entity;
    }
}
