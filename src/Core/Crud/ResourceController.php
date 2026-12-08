<?php

declare(strict_types=1);

namespace App\Core\Crud;

use App\Controller\AbstractController;
use App\Core\Upload\ImageUpload;
use App\Entity\Company;
use App\Routing\RouteRequirements;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * Contrôleur REST générique d'une ressource de module.
 *
 * Chaque ressource exposait jusqu'ici son propre contrôleur, recopié d'un autre :
 * pagination, résolution de la société, relations par identifiant et
 * suppression protégée y étaient réécrites à chaque fois, avec à chaque fois
 * leurs propres oublis (pas de tri, pas de recherche, création validée sans le
 * groupe Default, relation acceptée depuis une autre société…). Une ressource
 * déclare désormais ce qui lui est propre — entité, champs cherchables, triables,
 * filtrables, relations, énumérations, dates — et hérite du contrat commun :
 *
 *   GET    {prefix}             liste paginée : page, limit, q|search, sort, direction, filtres
 *   POST   {prefix}/create      création (201)
 *   GET    {prefix}/{id}        lecture
 *   PUT    {prefix}/{id}        modification (PATCH et POST acceptés)
 *   DELETE {prefix}/{id}        suppression (204, 409 si l'enregistrement est référencé)
 *
 * C'est exactement le contrat que suit le moteur de vues du frontend (liste,
 * formulaire, fiche) : une ressource déclarée ici est utilisable sans écrire
 * une ligne de React.
 *
 * Permissions : view_{resource}, create_{resource}, edit_{resource},
 * delete_{resource} sur le module de la ressource. L'administrateur passe outre.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
abstract class ResourceController extends AbstractController
{
    /** Champs jamais écrits depuis une requête. */
    private const PROTECTED_FIELDS = ['id', 'company', 'companyId', 'createdAt', 'updatedAt', 'createdBy', 'updatedBy'];

    // ── Déclaration de la ressource ─────────────────────────────────────────

    private ?ImageUpload $images = null;

    #[Required]
    public function setImageUpload(ImageUpload $images): void
    {
        $this->images = $images;
    }

    /** @return class-string */
    abstract protected static function entityClass(): string;

    /** Code du module propriétaire (permissions), ex. 'hr'. */
    abstract protected static function moduleCode(): string;

    /** Suffixe des permissions, ex. 'employees' → view_employees. */
    abstract protected static function permissionResource(): string;

    /**
     * Relations écrites par identifiant : clé de propriété => classe cible.
     * La requête peut envoyer `departmentId`, `department` (id) ou `department.id`.
     *
     * @return array<string, class-string>
     */
    protected static function relations(): array
    {
        return [];
    }

    /** @return array<string, class-string<\BackedEnum>> propriété => énumération */
    protected static function enums(): array
    {
        return [];
    }

    /** @return list<string> propriétés de type date/datetime */
    protected static function dates(): array
    {
        return [];
    }

    /** @return list<string> champs (chaînes) interrogés par ?q= */
    protected static function searchFields(): array
    {
        return [];
    }

    /** @return list<string> champs autorisés pour ?sort= */
    protected static function sortFields(): array
    {
        return ['createdAt', 'updatedAt'];
    }

    /**
     * Filtres de liste : paramètre de requête => [champ, opérateur].
     * Opérateurs : eq (défaut), gte, lte, like, ref (relation par identifiant).
     *
     * @return array<string, array{0: string, 1?: string}>
     */
    protected static function filters(): array
    {
        return [];
    }

    /** @return array{0: string, 1: string} tri par défaut */
    protected static function defaultSort(): array
    {
        return ['createdAt', 'DESC'];
    }

    /** Champs non écrits par l'API (calculés, gérés par un workflow…). */
    /**
     * Images de la ressource (photo, logo…) : champ => dossier sous /uploads.
     * Reçues en data URI (PNG, JPEG, WebP, 2 Mo au plus), contrôlées et
     * enregistrées ; null retire l'image ; le chemin déjà enregistré est laissé.
     *
     * @return array<string, string>
     */
    protected static function images(): array
    {
        return [];
    }

    protected static function readOnlyFields(): array
    {
        return [];
    }

    /**
     * Lignes rattachées (commande, facture, écriture) éditables depuis la fiche :
     *   ['class' => Line::class, 'parent' => 'order', 'collection' => 'lines',
     *    'relations' => ['product' => Product::class], 'dates' => [], 'enums' => []]
     * Routes : POST {prefix}/{id}/lines, PUT|PATCH|DELETE {prefix}/lines/{lineId}.
     *
     * @return array<string, mixed>|null
     */
    protected static function lineSpec(): ?array
    {
        return null;
    }

    /** Le parent accepte-t-il encore des modifications de lignes ? Clé d'erreur sinon. */
    protected function lineLock(object $parent): ?string
    {
        return null;
    }

    /** Recalcul du parent après une modification de ses lignes (totaux…). */
    protected function recompute(object $parent, EntityManagerInterface $em): void
    {
    }

    // ── Points d'extension ──────────────────────────────────────────────────

    /** Appelé après l'application de la requête, avant validation. */
    protected function prepare(object $entity, array $data, EntityManagerInterface $em, bool $creating): void
    {
    }

    /**
     * Règles métier qui demandent la base (chevauchement, solde…).
     *
     * @return array<string, list<string>> champ => messages
     */
    protected function check(object $entity, EntityManagerInterface $em, bool $creating): array
    {
        return [];
    }

    /** Appelé après l'écriture en base. */
    protected function afterSave(object $entity, EntityManagerInterface $em, bool $created): void
    {
    }

    /** Restreint la liste au-delà de la société (ex. « mes demandes »). */
    protected function customizeList(QueryBuilder $qb, Request $request): void
    {
    }

    protected function newEntity(): object
    {
        $class = static::entityClass();

        return new $class();
    }

    protected static function getDateTimeFields(): array
    {
        return static::dates();
    }

    protected static function getExcludedFields(): array
    {
        return [...self::PROTECTED_FIELDS, ...array_keys(static::relations()), ...array_keys(static::enums()), ...array_keys(static::images()), ...static::readOnlyFields()];
    }

    // ── Actions REST ────────────────────────────────────────────────────────

    #[Route(name: 'list', methods: ['GET'])]
    public function list(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('view_'.static::permissionResource(), static::moduleCode());

        $export = filter_var($request->query->get('export', false), FILTER_VALIDATE_BOOLEAN);
        ['page' => $page, 'limit' => $limit, 'offset' => $offset] = $this->getPaginationParams($request, $export ? 1000 : 200);
        if ($export) {
            $limit = 1000;
            $offset = 0;
        }

        $qb = $em->createQueryBuilder()->select('e')->from(static::entityClass(), 'e');

        if ($company = $this->listCompany($request, $em)) {
            $qb->andWhere('e.company = :company')->setParameter('company', $company);
        }

        $this->applySearch($qb, (string) ($request->query->get('q') ?? $request->query->get('search') ?? ''));
        $this->applyFilters($qb, $request);
        $this->customizeList($qb, $request);

        $total = (int) (clone $qb)->select('COUNT(e.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();

        [$sortField, $sortDirection] = static::defaultSort();
        $requested = (string) $request->query->get('sort', '');
        if (in_array($requested, static::sortFields(), true)) {
            $sortField = $requested;
            $sortDirection = 'asc' === strtolower((string) $request->query->get('direction', 'asc')) ? 'ASC' : 'DESC';
        }

        $items = $qb->orderBy('e.'.$sortField, $sortDirection)
            ->addOrderBy('e.id', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $this->jsonPaginated($items, $total, $page, $limit, ['groups' => ['summary']]);
    }

    #[Route(path: '/create', name: 'create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('create_'.static::permissionResource(), static::moduleCode());

        $entity = $this->newEntity();

        if (method_exists($entity, 'setCompany')) {
            $entity->setCompany($company = $this->resolveCompanyOrDefault($request, $em));

            // Devise par défaut : celle de la société (le formulaire peut en choisir une autre).
            if (method_exists($entity, 'setCurrency') && $company instanceof Company) {
                $entity->setCurrency(\App\Core\Localization\Localization::currency($company));
            }
        }

        return $this->persist($entity, $this->payload($request), $em, true);
    }

    #[Route(path: '/{id}', name: 'read', requirements: ['id' => RouteRequirements::UUID], methods: ['GET'])]
    public function read(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('view_'.static::permissionResource(), static::moduleCode());

        return $this->json($this->findOr404($id, $request, $em), context: ['groups' => ['summary', 'details']]);
    }

    #[Route(path: '/{id}', name: 'update', requirements: ['id' => RouteRequirements::UUID], methods: ['PUT', 'PATCH', 'POST'])]
    public function update(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_'.static::permissionResource(), static::moduleCode());

        return $this->persist($this->findOr404($id, $request, $em), $this->payload($request), $em, false);
    }

    #[Route(path: '/{id}', name: 'delete', requirements: ['id' => RouteRequirements::UUID], methods: ['DELETE'])]
    public function delete(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('delete_'.static::permissionResource(), static::moduleCode());

        $entity = $this->findOr404($id, $request, $em);

        try {
            $em->remove($entity);
            $em->flush();
        } catch (ForeignKeyConstraintViolationException $e) {
            $this->logErr($e, ['id' => $id]);
            throw new ConflictHttpException($this->getTranslator()->trans('http_error.request_cannot_be_processed', ['%id%' => $id], 'errors'), $e);
        }

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    #[Route(path: '/{id}/lines', name: 'line_create', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function createLine(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $spec = $this->requireLineSpec();
        $this->denyAccessUnlessGranted('edit_'.static::permissionResource(), static::moduleCode());

        $parent = $this->findOr404($id, $request, $em);
        if ($error = $this->lineLock($parent)) {
            return $this->lineError($error);
        }

        $line = new $spec['class']();
        $line->{'set'.ucfirst($spec['parent'])}($parent);

        return $this->writeLine($parent, $line, $this->payload($request), $spec, $em, true);
    }

    #[Route(path: '/lines/{lineId}', name: 'line_update', requirements: ['lineId' => RouteRequirements::UUID], methods: ['PUT', 'PATCH', 'POST'])]
    public function updateLine(string $lineId, Request $request, EntityManagerInterface $em): Response
    {
        $spec = $this->requireLineSpec();
        $this->denyAccessUnlessGranted('edit_'.static::permissionResource(), static::moduleCode());

        [$parent, $line] = $this->findLine($lineId, $request, $em, $spec);
        if ($error = $this->lineLock($parent)) {
            return $this->lineError($error);
        }

        return $this->writeLine($parent, $line, $this->payload($request), $spec, $em, false);
    }

    #[Route(path: '/lines/{lineId}', name: 'line_delete', requirements: ['lineId' => RouteRequirements::UUID], methods: ['DELETE'])]
    public function deleteLine(string $lineId, Request $request, EntityManagerInterface $em): Response
    {
        $spec = $this->requireLineSpec();
        $this->denyAccessUnlessGranted('edit_'.static::permissionResource(), static::moduleCode());

        [$parent, $line] = $this->findLine($lineId, $request, $em, $spec);
        if ($error = $this->lineLock($parent)) {
            return $this->lineError($error);
        }

        $collection = 'get'.ucfirst($spec['collection'] ?? 'lines');
        if (method_exists($parent, $collection)) {
            $parent->{$collection}()->removeElement($line);
        }
        $em->remove($line);
        $em->flush();
        $this->recompute($parent, $em);
        $em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    // ── Outils pour les sous-classes ────────────────────────────────────────

    /**
     * Charge l'enregistrement et vérifie qu'il appartient à la société de la requête.
     */
    protected function findOr404(string $id, Request $request, EntityManagerInterface $em): object
    {
        $entity = $this->getEntityOr404($em, static::entityClass(), $id);

        if (method_exists($entity, 'getCompany') && null !== $entity->getCompany()) {
            $user = $this->getUserOrThrow();
            $company = $entity->getCompany();

            if (!$user->isAdmin() && !$user->isAuthorizedForCompany($company)) {
                throw $this->createAccessDeniedException($this->getTranslator()->trans('http_error.forbidden', ['%id%' => $id], 'errors'));
            }
        }

        return $entity;
    }

    /**
     * Exécute une transition de workflow (approuver, valider, annuler…).
     *
     * @param callable(object): (string|null) $transition renvoie une clé de traduction (domaine validators) pour refuser
     */
    /**
     * @param string|null $permission droit propre de la transition (approve_leaves, post_invoices…) :
     *                                quand il est donné, il remplace le droit générique de modification,
     *                                pour qu'un droit fin accordé seul suffise
     */
    protected function transition(string $id, Request $request, EntityManagerInterface $em, callable $transition, ?string $permission = null): Response
    {
        $this->denyAccessUnlessGranted($permission ?? 'edit_'.static::permissionResource(), static::moduleCode());

        $entity = $this->findOr404($id, $request, $em);
        $error = $transition($entity);

        if (is_string($error)) {
            $message = $this->getTranslator()->trans($error, [], 'validators');

            return $this->json(['title' => $message, 'violations' => ['status' => [$message]]], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $em->flush();

        return $this->json($entity, context: ['groups' => ['summary', 'details']]);
    }

    /** @return array<string, mixed> */
    protected function payload(Request $request): array
    {
        if ('' === trim((string) $request->getContent())) {
            return [];
        }

        $data = json_decode((string) $request->getContent(), true);

        if (!is_array($data)) {
            throw new BadRequestHttpException($this->getTranslator()->trans('http_error.bad_request', [], 'errors'));
        }

        // Un champ vidé dans un formulaire arrive en chaîne vide : l'écrire tel
        // quel dans un nombre ou une date lèverait une TypeError, et une chaîne
        // vide n'est de toute façon pas une valeur.
        return array_map(static fn ($v) => is_string($v) && '' === trim($v) ? null : $v, $data);
    }

    // ── Mécanique interne ───────────────────────────────────────────────────

    private function persist(object $entity, array $data, EntityManagerInterface $em, bool $creating): Response
    {
        $violations = [];

        foreach (static::relations() as $property => $class) {
            if (!array_key_exists($property.'Id', $data) && !array_key_exists($property, $data)) {
                continue;
            }

            $raw = $data[$property.'Id'] ?? $data[$property] ?? null;
            $relatedId = is_array($raw) ? ($raw['id'] ?? null) : $raw;
            $setter = 'set'.ucfirst($property);

            if (null === $relatedId) {
                try {
                    $entity->{$setter}(null);
                } catch (\TypeError) {
                    $violations[$property][] = $this->getTranslator()->trans('resource.relation.required', [], 'validators');
                }
                continue;
            }

            $related = is_string($relatedId) && \Symfony\Component\Uid\Uuid::isValid($relatedId) ? $em->getRepository($class)->find($relatedId) : null;

            if (!$related || !$this->sameCompany($entity, $related)) {
                $violations[$property][] = $this->getTranslator()->trans('resource.relation.not_found', [], 'validators');
                continue;
            }

            $entity->{$setter}($related);
        }

        foreach (static::enums() as $property => $enumClass) {
            if (!array_key_exists($property, $data)) {
                continue;
            }

            $value = $data[$property];
            $case = null === $value ? null : $enumClass::tryFrom((string) $value);

            if (null !== $value && null === $case) {
                $violations[$property][] = $this->getTranslator()->trans('resource.enum.invalid', ['%value%' => (string) $value], 'validators');
                continue;
            }

            if (null !== $case) {
                $entity->{'set'.ucfirst($property)}($case);
            }
        }

        // Images : enregistrées seulement si tout le reste est valide ; l'ancienne
        // n'est retirée du disque qu'une fois la nouvelle écrite en base.
        $stored = [];
        $obsolete = [];
        foreach (static::images() as $field => $folder) {
            if (!array_key_exists($field, $data)) {
                continue;
            }
            $value = $data[$field];
            unset($data[$field]);
            $current = $entity->{'get'.ucfirst($field)}();
            if ($value === $current) {
                continue;
            }
            if (null === $value || '' === $value) {
                $entity->{'set'.ucfirst($field)}(null);
                $obsolete[] = $current;
                continue;
            }
            if (!ImageUpload::isDataUri($value) || null === $this->images) {
                $violations[$field][] = $this->getTranslator()->trans('upload.image.invalid', [], 'validators');
                continue;
            }
            $stored[$field] = [$value, $folder, $current];
        }

        // Un champ obligatoire vidé arrive à null : l'écrire lèverait une
        // TypeError (setter non nullable) et la requête échouerait en 400 sans
        // dire quel champ manque. On le signale comme une violation de champ.
        foreach ($data as $field => $value) {
            if (null !== $value || in_array($field, static::getExcludedFields(), true)) {
                continue;
            }

            $setter = 'set'.ucfirst((string) $field);
            if (method_exists($entity, $setter)) {
                $parameter = (new \ReflectionMethod($entity, $setter))->getParameters()[0] ?? null;
                if ($parameter && !$parameter->allowsNull()) {
                    $violations[$field][] = $this->getTranslator()->trans('resource.field.required', [], 'validators');
                    unset($data[$field]);
                }
            }
        }

        try {
            $this->edit($entity, $data);
        } catch (\InvalidArgumentException|\TypeError $e) {
            throw new BadRequestHttpException($this->getTranslator()->trans('http_error.bad_request', [], 'errors'), $e);
        }

        $this->prepare($entity, $data, $em, $creating);

        if ([] !== $violations) {
            return $this->json(['title' => $this->getTranslator()->trans('http_error.bad_request', [], 'errors'), 'violations' => $violations], 400);
        }

        if (null !== ($response = $this->validate($entity, null, ['Default', $creating ? 'Create' : 'Update']))) {
            return $response;
        }

        foreach ($this->check($entity, $em, $creating) as $field => $messages) {
            foreach ($messages as $message) {
                $violations[$field][] = $this->getTranslator()->trans($message, [], 'validators');
            }
        }

        // Longueurs de colonnes et champs obligatoires de la base, rattachés au
        // champ du formulaire (relation `customer` saisie par `customerId`).
        foreach (SchemaGuard::violations($em, $entity) as $field => $messages) {
            $key = isset($data[$field.'Id']) || array_key_exists($field.'Id', $data) ? $field.'Id' : $field;
            if (isset($violations[$key]) || isset($violations[$field])) {
                continue;
            }
            foreach ($messages as [$message, $parameters]) {
                $violations[$key][] = $this->getTranslator()->trans($message, $parameters, 'validators');
            }
        }

        if ([] !== $violations) {
            return $this->json(['title' => $this->getTranslator()->trans('http_error.bad_request', [], 'errors'), 'violations' => $violations], 400);
        }

        foreach ($stored as $field => [$dataUri, $folder, $current]) {
            try {
                $entity->{'set'.ucfirst($field)}($this->images->store($dataUri, $folder));
                $obsolete[] = $current;
            } catch (\InvalidArgumentException|\RuntimeException $e) {
                return $this->json(['title' => $this->getTranslator()->trans('http_error.bad_request', [], 'errors'), 'violations' => [$field => [$this->getTranslator()->trans($e->getMessage(), [], 'validators')]]], 400);
            }
        }

        if ($creating) {
            $em->persist($entity);
        }

        try {
            $em->flush();
        } catch (UniqueConstraintViolationException $e) {
            $this->logErr($e);
            throw new ConflictHttpException($this->getTranslator()->trans('resource.unique', [], 'validators'), $e);
        }

        foreach ($obsolete as $path) {
            $this->images?->remove($path);
        }

        $this->afterSave($entity, $em, $creating);

        return $this->json($entity, $creating ? Response::HTTP_CREATED : Response::HTTP_OK, context: ['groups' => ['summary', 'details']]);
    }

    private function sameCompany(object $entity, object $related): bool
    {
        if (!method_exists($entity, 'getCompany') || !method_exists($related, 'getCompany')) {
            return true;
        }

        $own = $entity->getCompany();
        $other = $related->getCompany();

        return null === $own || null === $other || $own->getId() === $other->getId();
    }

    /**
     * Société filtrant la liste : celle de la requête, sinon la société par défaut.
     * Un administrateur sans société active voit toutes les sociétés.
     */
    protected function listCompany(Request $request, EntityManagerInterface $em): ?Company
    {
        if (!method_exists(static::entityClass(), 'getCompany')) {
            return null;
        }

        $user = $this->getUserOrThrow();

        try {
            return $this->resolveCompanyOrThrow($request, $em);
        } catch (BadRequestHttpException $e) {
            if ($user->isAdmin()) {
                return null;
            }

            $default = $user->getDefaultCompany();
            if (!$default) {
                throw $e;
            }

            return $default;
        }
    }

    protected function resolveCompanyOrDefault(Request $request, EntityManagerInterface $em): Company
    {
        try {
            return $this->resolveCompanyOrThrow($request, $em);
        } catch (BadRequestHttpException $e) {
            $default = $this->getUserOrThrow()->getDefaultCompany();
            if (!$default) {
                throw $e;
            }

            return $default;
        }
    }

    private function applySearch(QueryBuilder $qb, string $term): void
    {
        $term = trim($term);
        $fields = static::searchFields();

        if ('' === $term || [] === $fields) {
            return;
        }

        $or = $qb->expr()->orX();
        foreach ($fields as $field) {
            // « relation.champ » : recherche dans l'enregistrement lié (jointure gauche).
            if (str_contains($field, '.')) {
                [$relation, $property] = explode('.', $field, 2);
                $alias = 'search_'.$relation;
                if (!in_array($alias, $qb->getAllAliases(), true)) {
                    $qb->leftJoin('e.'.$relation, $alias);
                }
                $or->add(sprintf('LOWER(%s.%s) LIKE :q', $alias, $property));
                continue;
            }
            $or->add(sprintf('LOWER(e.%s) LIKE :q', $field));
        }

        $qb->andWhere($or)->setParameter('q', '%'.mb_strtolower($term).'%');
    }

    private function applyFilters(QueryBuilder $qb, Request $request): void
    {
        $index = 0;

        foreach (static::filters() as $param => $definition) {
            $value = $request->query->get($param);

            if (null === $value || '' === $value) {
                continue;
            }

            $field = $definition[0];
            $op = $definition[1] ?? 'eq';
            $key = 'f'.$index++;

            if ('ref' === $op && !\Symfony\Component\Uid\Uuid::isValid((string) $value)) {
                continue;
            }

            if (in_array($value, ['true', 'false'], true)) {
                $value = 'true' === $value;
            } elseif (in_array($op, ['gte', 'lte'], true) && preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $value)) {
                $value = new \DateTime((string) $value.('lte' === $op && 10 === strlen((string) $value) ? ' 23:59:59' : ''));
            }

            match ($op) {
                'gte' => $qb->andWhere(sprintf('e.%s >= :%s', $field, $key)),
                'lte' => $qb->andWhere(sprintf('e.%s <= :%s', $field, $key)),
                'like' => $qb->andWhere(sprintf('LOWER(e.%s) LIKE :%s', $field, $key)),
                'ref' => $qb->andWhere(sprintf('IDENTITY(e.%s) = :%s', $field, $key)),
                default => $qb->andWhere(sprintf('e.%s = :%s', $field, $key)),
            };

            $qb->setParameter($key, 'like' === $op ? '%'.mb_strtolower((string) $value).'%' : $value);
        }
    }

    // ── Lignes ──────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function requireLineSpec(): array
    {
        $spec = static::lineSpec();

        if (null === $spec) {
            throw $this->createNotFoundException();
        }

        return $spec;
    }

    /** @return array{0: object, 1: object} */
    private function findLine(string $lineId, Request $request, EntityManagerInterface $em, array $spec): array
    {
        $line = $em->getRepository($spec['class'])->find($lineId);

        if (!$line) {
            throw $this->createNotFoundException();
        }

        $parent = $line->{'get'.ucfirst($spec['parent'])}();
        $this->findOr404((string) $parent->getId(), $request, $em);

        return [$parent, $line];
    }

    private function lineError(string $key): Response
    {
        $message = $this->getTranslator()->trans($key, [], 'validators');

        return $this->json(['title' => $message, 'violations' => ['lines' => [$message]]], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function writeLine(object $parent, object $line, array $data, array $spec, EntityManagerInterface $em, bool $creating): Response
    {
        $violations = [];

        foreach ($spec['relations'] ?? [] as $property => $class) {
            if (!array_key_exists($property.'Id', $data) && !array_key_exists($property, $data)) {
                continue;
            }

            $raw = $data[$property.'Id'] ?? $data[$property] ?? null;
            $relatedId = is_array($raw) ? ($raw['id'] ?? null) : $raw;
            unset($data[$property.'Id'], $data[$property]);

            if (null === $relatedId) {
                $line->{'set'.ucfirst($property)}(null);
                continue;
            }

            $related = is_string($relatedId) && \Symfony\Component\Uid\Uuid::isValid($relatedId) ? $em->getRepository($class)->find($relatedId) : null;
            if (!$related || !$this->sameCompany($parent, $related)) {
                $violations[$property][] = $this->getTranslator()->trans('resource.relation.not_found', [], 'validators');
                continue;
            }

            $line->{'set'.ucfirst($property)}($related);
        }

        foreach ($spec['enums'] ?? [] as $property => $enumClass) {
            if (isset($data[$property])) {
                $case = $enumClass::tryFrom((string) $data[$property]);
                null === $case
                    ? $violations[$property][] = $this->getTranslator()->trans('resource.enum.invalid', ['%value%' => (string) $data[$property]], 'validators')
                    : $line->{'set'.ucfirst($property)}($case);
                unset($data[$property]);
            }
        }

        foreach ($data as $field => $value) {
            if (in_array($field, ['id', $spec['parent'], ...($spec['readOnly'] ?? [])], true)) {
                unset($data[$field]);
                continue;
            }
            if (null === $value && method_exists($line, 'set'.ucfirst((string) $field))) {
                $parameter = (new \ReflectionMethod($line, 'set'.ucfirst((string) $field)))->getParameters()[0] ?? null;
                if ($parameter && !$parameter->allowsNull()) {
                    $violations[$field][] = $this->getTranslator()->trans('resource.field.required', [], 'validators');
                    unset($data[$field]);
                }
            }
        }

        $accessor = \Symfony\Component\PropertyAccess\PropertyAccess::createPropertyAccessorBuilder()->enableMagicCall()->getPropertyAccessor();
        foreach ($data as $field => $value) {
            if ($accessor->isWritable($line, (string) $field)) {
                if (in_array($field, $spec['dates'] ?? [], true) && is_string($value)) {
                    $value = new \DateTime($value);
                }
                try {
                    $accessor->setValue($line, (string) $field, $value);
                } catch (\TypeError|\InvalidArgumentException) {
                    $violations[$field][] = $this->getTranslator()->trans('resource.field.invalid', [], 'validators');
                }
            }
        }

        if (method_exists($line, 'compute')) {
            $line->compute();
        }

        if ([] === $violations) {
            foreach ($this->container->get('validator')->validate($line, null, ['Default']) as $error) {
                $violations[$error->getPropertyPath()][] = $error->getMessage();
            }
        }

        if ([] !== $violations) {
            return $this->json(['title' => $this->getTranslator()->trans('http_error.bad_request', [], 'errors'), 'violations' => $violations], 400);
        }

        if ($creating) {
            $collection = 'get'.ucfirst($spec['collection'] ?? 'lines');
            if (method_exists($parent, $collection) && !$parent->{$collection}()->contains($line)) {
                $parent->{$collection}()->add($line);
            }
            $em->persist($line);
        }

        $em->flush();
        $this->recompute($parent, $em);
        $em->flush();

        return $this->json($line, $creating ? Response::HTTP_CREATED : Response::HTTP_OK, context: ['groups' => ['summary', 'details']]);
    }
}
