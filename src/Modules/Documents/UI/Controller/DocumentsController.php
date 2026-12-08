<?php

declare(strict_types=1);

namespace App\Modules\Documents\UI\Controller;

use App\Controller\AbstractController;
use App\Core\Chatter\RecordResolver;
use App\Entity\Company;
use App\Entity\Module;
use App\Entity\User;
use App\Modules\Documents\Application\DocumentStorage;
use App\Modules\Documents\Domain\Entity\Document;
use App\Modules\Documents\Domain\Entity\DocumentVersion;
use App\Modules\Documents\Domain\Entity\Folder;
use App\Modules\Documents\Domain\Entity\ShareLink;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * API des documents (GED) de la société active.
 *
 * - Dossiers en arborescence ; un dossier privé (et tout ce qu'il contient)
 *   n'est visible que de son propriétaire et des administrateurs.
 * - Documents : envoi de fichiers (plusieurs à la fois), nom, étiquettes,
 *   description, déplacement, fiche liée, archivage ; versions successives
 *   (nouvelle version, restauration d'une ancienne).
 * - Téléchargement et aperçu par l'API seulement (fichiers privés).
 * - Liens de partage externes : jeton montré une fois, expiration
 *   obligatoire (90 jours au plus), révocables ; téléchargement public par
 *   `/system/documents/share/{jeton}`.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(name: 'documents_')]
class DocumentsController extends AbstractController
{
    private const MODULE = 'documents';
    private const PAGE = 60;
    private const MAX_SHARE_DAYS = 90;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DocumentStorage $storage,
        private readonly RecordResolver $records,
    ) {
    }

    // ── Dossiers ────────────────────────────────────────────────────────────

    /** Arborescence des dossiers visibles, avec le nombre de documents de chacun. */
    #[Route(path: '/api/documents/folders', name: 'folders', methods: ['GET'])]
    public function folders(Request $request): Response
    {
        $this->denyAccessUnlessGranted('view_documents', self::MODULE);
        $me = $this->getUserOrThrow();
        $company = $this->resolveCompanyOrThrow($request, $this->em);
        $folders = $this->visibleFolders($company, $me);
        $counts = [];
        if ([] !== $folders) {
            foreach ($this->em->createQueryBuilder()->select('IDENTITY(d.folder) AS folder', 'COUNT(d.id) AS n')->from(Document::class, 'd')
                ->where('d.company = :company AND d.archived = false')->setParameter('company', $company)
                ->groupBy('d.folder')->getQuery()->getArrayResult() as $row) {
                $counts[(string) $row['folder']] = (int) $row['n'];
            }
        }
        $data = array_map(fn (Folder $f) => $this->folderJson($f, $me) + ['count' => $counts[(string) $f->getId()] ?? 0], $folders);
        usort($data, static fn (array $a, array $b) => strcoll(mb_strtolower($a['name']), mb_strtolower($b['name'])));

        return $this->json(['data' => $data, 'tags' => $this->tags($company)]);
    }

    #[Route(path: '/api/documents/folders', name: 'folder_create', methods: ['POST'])]
    public function createFolder(Request $request): Response
    {
        $this->denyAccessUnlessGranted('create_document_folders', self::MODULE);
        $me = $this->getUserOrThrow();
        $company = $this->resolveCompanyOrThrow($request, $this->em);
        $folder = (new Folder())->setCompany($company)->setOwner($me);
        $refusal = $this->fillFolder($folder, $request->toArray(), $company, $me);
        if (null !== $refusal) {
            return $refusal;
        }
        $this->em->persist($folder);
        $this->em->flush();

        return $this->json($this->folderJson($folder, $me) + ['count' => 0], Response::HTTP_CREATED);
    }

    #[Route(path: '/api/documents/folders/{id}', name: 'folder_update', requirements: ['id' => RouteRequirements::UUID], methods: ['PUT'])]
    public function updateFolder(string $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('edit_document_folders', self::MODULE);
        $me = $this->getUserOrThrow();
        $company = $this->resolveCompanyOrThrow($request, $this->em);
        $folder = $this->folderOr404($id, $company, $me);
        if (!$this->canManageFolder($folder, $me)) {
            return $this->refuse('documents.folder.not_yours', 'name', Response::HTTP_FORBIDDEN);
        }
        $refusal = $this->fillFolder($folder, $request->toArray(), $company, $me);
        if (null !== $refusal) {
            return $refusal;
        }
        $this->em->flush();

        return $this->json($this->folderJson($folder, $me));
    }

    /** Suppression d'un dossier vide (ni document, archivé compris, ni sous-dossier). */
    #[Route(path: '/api/documents/folders/{id}', name: 'folder_delete', requirements: ['id' => RouteRequirements::UUID], methods: ['DELETE'])]
    public function deleteFolder(string $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('delete_document_folders', self::MODULE);
        $me = $this->getUserOrThrow();
        $company = $this->resolveCompanyOrThrow($request, $this->em);
        $folder = $this->folderOr404($id, $company, $me);
        if (!$this->canManageFolder($folder, $me)) {
            return $this->refuse('documents.folder.not_yours', 'name', Response::HTTP_FORBIDDEN);
        }
        $documents = (int) $this->em->createQueryBuilder()->select('COUNT(d.id)')->from(Document::class, 'd')->where('d.folder = :f')->setParameter('f', $folder)->getQuery()->getSingleScalarResult();
        $children = (int) $this->em->createQueryBuilder()->select('COUNT(f.id)')->from(Folder::class, 'f')->where('f.parent = :f')->setParameter('f', $folder)->getQuery()->getSingleScalarResult();
        if ($documents > 0 || $children > 0) {
            return $this->refuse('documents.folder.not_empty', 'name', Response::HTTP_CONFLICT);
        }
        $this->em->remove($folder);
        $this->em->flush();

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    // ── Documents ───────────────────────────────────────────────────────────

    /**
     * Documents visibles : d'un dossier (`folder`, sous-dossiers compris avec
     * `deep=1`), recherche `q` (nom, étiquettes, description, nom du fichier),
     * `tag`, `mine`, `recent` (30 derniers jours), `record=module:ressource:id`,
     * `archived`. Plus récents d'abord ; `page`.
     */
    #[Route(path: '/api/documents/files', name: 'files', methods: ['GET'])]
    public function files(Request $request): Response
    {
        $this->denyAccessUnlessGranted('view_documents', self::MODULE);
        $me = $this->getUserOrThrow();
        $company = $this->resolveCompanyOrThrow($request, $this->em);
        $visible = $this->visibleFolders($company, $me);
        $visibleIds = array_map(static fn (Folder $f) => $f->getId(), $visible);
        $qb = $this->em->createQueryBuilder()->select('d')->from(Document::class, 'd')
            ->where('d.company = :company')->setParameter('company', $company)
            ->andWhere('d.archived = :archived')->setParameter('archived', $request->query->getBoolean('archived'));
        if ([] === $visibleIds) {
            return $this->json(['data' => [], 'meta' => ['total' => 0, 'page' => 1, 'pages' => 1]]);
        }
        $folderId = (string) $request->query->get('folder', '');
        if ('' !== $folderId) {
            $folder = $this->folderOr404($folderId, $company, $me);
            $ids = $request->query->getBoolean('deep') ? array_map(static fn (Folder $f) => $f->getId(), array_filter($visible, static fn (Folder $f) => $f->isWithin($folder))) : [$folder->getId()];
            $qb->andWhere('d.folder IN (:folders)')->setParameter('folders', $ids);
        } else {
            $qb->andWhere('d.folder IN (:folders)')->setParameter('folders', $visibleIds);
        }
        $q = mb_strtolower(trim((string) $request->query->get('q', '')));
        if ('' !== $q) {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $named = $this->em->createQueryBuilder()->select('IDENTITY(v.document)')->from(DocumentVersion::class, 'v')->where('LOWER(v.fileName) LIKE :q')->getDQL();
            $qb->andWhere("LOWER(d.name) LIKE :q OR LOWER(d.description) LIKE :q OR d.tagIndex LIKE :q OR d.id IN ({$named})")->setParameter('q', $like);
        }
        $tag = trim((string) $request->query->get('tag', ''));
        if ('' !== $tag) {
            $qb->andWhere('d.tagIndex LIKE :tag')->setParameter('tag', '%|'.addcslashes(mb_strtolower(str_replace('|', ' ', $tag)), '%_\\').'|%');
        }
        if ($request->query->getBoolean('mine')) {
            $qb->andWhere('d.owner = :me')->setParameter('me', $me);
        }
        if ($request->query->getBoolean('recent')) {
            $qb->andWhere('d.updatedAt >= :since')->setParameter('since', new \DateTimeImmutable('-30 days'));
        }
        $record = (string) $request->query->get('record', '');
        if (1 === preg_match('/^([a-z][a-z0-9_]*:[a-z][a-z0-9-]*):([0-9a-f-]{36})$/', $record, $m)) {
            $qb->andWhere('d.recordKey = :rk AND d.recordId = :rid')->setParameter('rk', $m[1])->setParameter('rid', $m[2]);
        }
        $total = (int) (clone $qb)->select('COUNT(d.id)')->getQuery()->getSingleScalarResult();
        $page = max(1, $request->query->getInt('page', 1));
        $rows = $qb->orderBy('d.updatedAt', 'DESC')->addOrderBy('d.name', 'ASC')->setFirstResult(($page - 1) * self::PAGE)->setMaxResults(self::PAGE)->getQuery()->getResult();

        return $this->json(['data' => array_map(fn (Document $d) => $this->documentJson($d, $me), $rows), 'meta' => ['total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / self::PAGE))]]);
    }

    /** Envoi de fichiers (multipart `files[]`, `folderId`, `tags[]`) : un document par fichier. */
    #[Route(path: '/api/documents/files', name: 'upload', methods: ['POST'])]
    public function upload(Request $request): Response
    {
        $this->denyAccessUnlessGranted('create_documents', self::MODULE);
        $me = $this->getUserOrThrow();
        $company = $this->resolveCompanyOrThrow($request, $this->em);
        $folder = $this->folderOr404((string) $request->request->get('folderId', ''), $company, $me);
        $files = array_values(array_filter((array) ($request->files->all()['files'] ?? []), static fn ($f) => $f instanceof UploadedFile));
        if ([] === $files) {
            return $this->refuse('documents.file.missing', 'files');
        }
        if (count($files) > DocumentStorage::MAX_FILES) {
            return $this->refuse('documents.file.too_many', 'files');
        }
        foreach ($files as $file) {
            if (null !== ($key = $this->storage->refusal($file))) {
                return $this->refuse($key, 'files');
            }
        }
        $record = null;
        if ('' !== (string) $request->request->get('record', '')) {
            $record = $this->resolveRecord((string) $request->request->get('record'), $request, $company);
            if (null === $record) {
                return $this->refuse('documents.record.not_found', 'record');
            }
        }
        $tags = array_values(array_map('strval', (array) ($request->request->all()['tags'] ?? [])));
        $created = [];
        foreach ($files as $file) {
            $version = $this->storage->store($file)->setUploadedBy($me);
            $document = (new Document($folder))->setCompany($company)->setOwner($me)->setName(DocumentStorage::title($version->getFileName()))->setTags($tags);
            if (null !== $record) {
                $document->setRecord($record['key'], $record['id'], $record['label']);
            }
            $document->addVersion($version);
            $this->em->persist($document);
            $created[] = $document;
        }
        $this->em->flush();

        return $this->json(['data' => array_map(fn (Document $d) => $this->documentJson($d, $me), $created)], Response::HTTP_CREATED);
    }

    #[Route(path: '/api/documents/files/{id}', name: 'show', requirements: ['id' => RouteRequirements::UUID], methods: ['GET'])]
    public function show(string $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('view_documents', self::MODULE);
        $me = $this->getUserOrThrow();
        $document = $this->documentOr404($id, $request, $me);

        return $this->json($this->documentJson($document, $me, true));
    }

    /** Nom, description, étiquettes, dossier, fiche liée (`record: "module:ressource:id"` ou null), archivage. */
    #[Route(path: '/api/documents/files/{id}', name: 'update', requirements: ['id' => RouteRequirements::UUID], methods: ['PUT'])]
    public function update(string $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('edit_documents', self::MODULE);
        $me = $this->getUserOrThrow();
        $company = $this->resolveCompanyOrThrow($request, $this->em);
        $document = $this->documentOr404($id, $request, $me);
        $payload = $request->toArray();
        if (array_key_exists('name', $payload)) {
            $name = trim((string) $payload['name']);
            if ('' === $name) {
                return $this->refuse('documents.name.required', 'name');
            }
            $document->setName(mb_substr($name, 0, 200));
        }
        if (array_key_exists('description', $payload)) {
            $description = trim((string) $payload['description']);
            if (mb_strlen($description) > 5000) {
                return $this->refuse('documents.text.too_long', 'description');
            }
            $document->setDescription('' === $description ? null : $description);
        }
        if (array_key_exists('tags', $payload)) {
            $document->setTags(array_values(array_map('strval', (array) $payload['tags'])));
        }
        if (array_key_exists('folderId', $payload)) {
            $document->setFolder($this->folderOr404((string) $payload['folderId'], $company, $me));
        }
        if (array_key_exists('record', $payload)) {
            if (null === $payload['record'] || '' === $payload['record']) {
                $document->setRecord(null, null, null);
            } else {
                $record = $this->resolveRecord((string) $payload['record'], $request, $company);
                if (null === $record) {
                    return $this->refuse('documents.record.not_found', 'record');
                }
                $document->setRecord($record['key'], $record['id'], $record['label']);
            }
        }
        if (array_key_exists('archived', $payload)) {
            $document->setArchived((bool) $payload['archived']);
        }
        $this->em->flush();

        return $this->json($this->documentJson($document, $me, true));
    }

    /** Suppression définitive (fichiers de toutes les versions compris). */
    #[Route(path: '/api/documents/files/{id}', name: 'delete', requirements: ['id' => RouteRequirements::UUID], methods: ['DELETE'])]
    public function delete(string $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('delete_documents', self::MODULE);
        $me = $this->getUserOrThrow();
        $document = $this->documentOr404($id, $request, $me);
        $versions = $document->getVersions()->toArray();
        $this->em->remove($document);
        $this->em->flush();
        foreach ($versions as $version) {
            $this->storage->remove($version);
        }

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /** Fichier courant, ou une version (`version=N`) ; aperçu en ligne pour images et PDF (`download=1` force le téléchargement). */
    #[Route(path: '/api/documents/files/{id}/download', name: 'download', requirements: ['id' => RouteRequirements::UUID], methods: ['GET'])]
    public function download(string $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('view_documents', self::MODULE);
        $me = $this->getUserOrThrow();
        $document = $this->documentOr404($id, $request, $me);
        $number = $request->query->getInt('version');
        $version = $document->current();
        if ($number > 0) {
            $version = null;
            foreach ($document->getVersions() as $candidate) {
                if ($candidate->getNumber() === $number) {
                    $version = $candidate;
                }
            }
        }
        if (null === $version) {
            throw $this->createNotFoundException();
        }

        return $this->serve($version, $request->query->getBoolean('download'));
    }

    /** Nouvelle version (multipart `file`, `comment`). */
    #[Route(path: '/api/documents/files/{id}/versions', name: 'version_add', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function addVersion(string $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('edit_documents', self::MODULE);
        $me = $this->getUserOrThrow();
        $document = $this->documentOr404($id, $request, $me);
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return $this->refuse('documents.file.missing', 'file');
        }
        if (null !== ($key = $this->storage->refusal($file))) {
            return $this->refuse($key, 'file');
        }
        $comment = trim((string) $request->request->get('comment', ''));
        $version = $this->storage->store($file)->setUploadedBy($me)->setComment('' === $comment ? null : mb_substr($comment, 0, 255));
        $document->addVersion($version);
        $this->em->flush();

        return $this->json($this->documentJson($document, $me, true), Response::HTTP_CREATED);
    }

    /** Restaure une ancienne version : elle redevient le fichier courant (copie en nouvelle version, l'historique est gardé). */
    #[Route(path: '/api/documents/files/{id}/versions/{number}/restore', name: 'version_restore', requirements: ['id' => RouteRequirements::UUID, 'number' => '\d+'], methods: ['POST'])]
    public function restoreVersion(string $id, int $number, Request $request): Response
    {
        $this->denyAccessUnlessGranted('edit_documents', self::MODULE);
        $me = $this->getUserOrThrow();
        $document = $this->documentOr404($id, $request, $me);
        $source = null;
        foreach ($document->getVersions() as $candidate) {
            if ($candidate->getNumber() === $number) {
                $source = $candidate;
            }
        }
        if (null === $source || $source === $document->current()) {
            return $this->refuse('documents.version.unknown', 'version');
        }
        $path = $this->storage->absolutePath($source);
        if (null === $path) {
            return $this->refuse('documents.version.missing', 'version');
        }
        $copy = $this->storage->store(new UploadedFile($this->copyToTemp($path), $source->getFileName(), $source->getMimeType(), null, true))
            ->setUploadedBy($me)->setComment($this->getTranslator()->trans('documents.version.restored', ['%number%' => $number], 'validators'));
        $document->addVersion($copy);
        $this->em->flush();

        return $this->json($this->documentJson($document, $me, true));
    }

    // ── Partage ─────────────────────────────────────────────────────────────

    /** Crée un lien de partage externe ; le lien complet n'est renvoyé qu'ici. */
    #[Route(path: '/api/documents/files/{id}/shares', name: 'share_create', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function createShare(string $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('create_document_shares', self::MODULE);
        $me = $this->getUserOrThrow();
        $document = $this->documentOr404($id, $request, $me);
        $payload = $request->toArray();
        $expires = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($payload['expiresAt'] ?? ''));
        $today = new \DateTimeImmutable('today');
        if (false === $expires || $expires < $today || $expires > $today->modify('+'.self::MAX_SHARE_DAYS.' days')) {
            return $this->refuse('documents.share.expiry', 'expiresAt');
        }
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $note = mb_substr(trim((string) ($payload['note'] ?? '')), 0, 120);
        $share = (new ShareLink($document, hash('sha256', $token), $expires))->setNote('' === $note ? null : $note);
        $this->em->persist($share);
        $this->em->flush();

        // Adresse publique de l'installation si elle est déclarée (derrière un proxy, l'hôte de la requête peut être interne).
        $public = trim((string) ($_SERVER['APP_FRONTEND_URL'] ?? $_ENV['APP_FRONTEND_URL'] ?? ''));
        $base = 1 === preg_match('#^https?://[^\s/]+#', $public) ? rtrim($public, '/') : $request->getSchemeAndHttpHost();

        return $this->json($this->shareJson($share) + ['url' => $base.'/system/documents/share/'.$token], Response::HTTP_CREATED);
    }

    #[Route(path: '/api/documents/files/{id}/shares', name: 'shares', requirements: ['id' => RouteRequirements::UUID], methods: ['GET'])]
    public function shares(string $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('view_documents', self::MODULE);
        $document = $this->documentOr404($id, $request, $this->getUserOrThrow());
        $shares = $this->em->getRepository(ShareLink::class)->findBy(['document' => $document], ['createdAt' => 'DESC']);

        return $this->json(['data' => array_map(fn (ShareLink $s) => $this->shareJson($s), $shares)]);
    }

    #[Route(path: '/api/documents/shares/{id}/revoke', name: 'share_revoke', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function revokeShare(string $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('create_document_shares', self::MODULE);
        $me = $this->getUserOrThrow();
        $share = $this->em->getRepository(ShareLink::class)->find($id);
        if (null === $share) {
            throw $this->createNotFoundException();
        }
        $this->documentOr404((string) $share->getDocument()->getId(), $request, $me);
        $share->revoke();
        $this->em->flush();

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /** Téléchargement public d'un document partagé (sans compte). */
    #[Route(path: '/system/documents/share/{token}', name: 'share_public', requirements: ['token' => '[A-Za-z0-9_-]{43}'], methods: ['GET'])]
    public function publicShare(string $token): Response
    {
        $module = $this->em->getRepository(Module::class)->findOneBy(['code' => self::MODULE, 'installed' => true, 'enabled' => true]);
        $share = null === $module ? null : $this->em->getRepository(ShareLink::class)->findOneBy(['tokenHash' => hash('sha256', $token)]);
        if (null === $share || !$share->isUsable(new \DateTimeImmutable('today'))) {
            $message = $this->getTranslator()->trans('documents.share.unavailable', [], 'validators');

            return new Response(htmlspecialchars($message), Response::HTTP_NOT_FOUND, ['Content-Type' => 'text/plain; charset=utf-8', 'X-Robots-Tag' => 'noindex', 'Cache-Control' => 'no-store']);
        }
        $version = $share->getDocument()->current();
        if (null === $version) {
            throw $this->createNotFoundException();
        }
        $share->countDownload();
        $this->em->flush();
        $response = $this->serve($version, false);
        $response->headers->set('X-Robots-Tag', 'noindex');
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    // ── Outils ──────────────────────────────────────────────────────────────

    /**
     * Dossiers visibles de la société : hors dossiers privés d'autrui (et leurs descendants).
     *
     * @return list<Folder>
     */
    private function visibleFolders(Company $company, User $me): array
    {
        /** @var list<Folder> $all */
        $all = $this->em->getRepository(Folder::class)->findBy(['company' => $company]);

        return array_values(array_filter($all, fn (Folder $f) => $this->canSee($f, $me)));
    }

    private function canSee(Folder $folder, User $me): bool
    {
        if ($me->isAdmin()) {
            return true;
        }
        for ($node = $folder, $guard = 0; null !== $node && $guard < 64; $node = $node->getParent(), ++$guard) {
            if ($node->isPrivate() && $node->getOwner()?->getId() !== $me->getId()) {
                return false;
            }
        }

        return true;
    }

    /** Un dossier se gère par son propriétaire, par qui a le droit de gérer les dossiers, ou par un administrateur. */
    private function canManageFolder(Folder $folder, User $me): bool
    {
        return $me->isAdmin() || $folder->getOwner()?->getId() === $me->getId() || $this->isGranted('manage_document_folders', self::MODULE);
    }

    private function folderOr404(string $id, Company $company, User $me): Folder
    {
        $folder = Uuid::isValid($id) ? $this->em->getRepository(Folder::class)->find($id) : null;
        if (null === $folder || $folder->getCompany()?->getId() !== $company->getId() || !$this->canSee($folder, $me)) {
            throw $this->createNotFoundException($this->getTranslator()->trans('documents.folder.not_found', [], 'validators'));
        }

        return $folder;
    }

    private function documentOr404(string $id, Request $request, User $me): Document
    {
        $company = $this->resolveCompanyOrThrow($request, $this->em);
        $document = $this->em->getRepository(Document::class)->find($id);
        if (null === $document || $document->getCompany()?->getId() !== $company->getId() || !$this->canSee($document->getFolder(), $me)) {
            throw $this->createNotFoundException($this->getTranslator()->trans('documents.document.not_found', [], 'validators'));
        }

        return $document;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function fillFolder(Folder $folder, array $payload, Company $company, User $me): ?Response
    {
        if (array_key_exists('name', $payload) || null === $folder->getId()) {
            $name = trim((string) ($payload['name'] ?? ''));
            if ('' === $name) {
                return $this->refuse('documents.folder.name_required', 'name');
            }
            $folder->setName(mb_substr($name, 0, 120));
        }
        if (array_key_exists('description', $payload)) {
            $description = trim((string) $payload['description']);
            $folder->setDescription('' === $description ? null : mb_substr($description, 0, 255));
        }
        if (array_key_exists('parentId', $payload)) {
            $parent = null === $payload['parentId'] || '' === $payload['parentId'] ? null : $this->folderOr404((string) $payload['parentId'], $company, $me);
            if (null !== $parent && null !== $folder->getId() && $parent->isWithin($folder)) {
                return $this->refuse('documents.folder.loop', 'parentId');
            }
            $folder->setParent($parent);
        }
        if (array_key_exists('private', $payload)) {
            $folder->setPrivate((bool) $payload['private']);
        }
        // Deux dossiers frères ne portent pas le même nom.
        foreach ($this->em->getRepository(Folder::class)->findBy(['company' => $company, 'parent' => $folder->getParent()]) as $sibling) {
            if ($sibling !== $folder && mb_strtolower($sibling->getName()) === mb_strtolower($folder->getName())) {
                return $this->refuse('documents.folder.duplicate', 'name', Response::HTTP_CONFLICT);
            }
        }

        return null;
    }

    /** @return array{key: string, id: string, label: string}|null */
    private function resolveRecord(string $value, Request $request, Company $company): ?array
    {
        if (1 !== preg_match('/^([a-z][a-z0-9_]*):([a-z][a-z0-9-]*):([0-9a-f-]{36})$/', $value, $m)) {
            return null;
        }
        $resolved = $this->records->resolve($m[1], $m[2], $m[3], $request->getLocale(), $company);

        return null === $resolved ? null : ['key' => $resolved['key'], 'id' => $m[3], 'label' => (string) $resolved['label']];
    }

    /** @return list<string> étiquettes utilisées dans la société, les plus fréquentes d'abord */
    private function tags(Company $company): array
    {
        $count = [];
        foreach ($this->em->createQueryBuilder()->select('d.tags')->from(Document::class, 'd')->where('d.company = :c AND d.archived = false')->setParameter('c', $company)->getQuery()->getArrayResult() as $row) {
            foreach ((array) $row['tags'] as $tag) {
                $count[$tag] = ($count[$tag] ?? 0) + 1;
            }
        }
        arsort($count);

        return array_slice(array_map('strval', array_keys($count)), 0, 50);
    }

    private function serve(DocumentVersion $version, bool $download): Response
    {
        $path = $this->storage->absolutePath($version);
        if (null === $path) {
            throw $this->createNotFoundException();
        }
        $inline = !$download && in_array($version->getMimeType(), DocumentStorage::INLINE_TYPES, true);
        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', $inline ? $version->getMimeType() : 'application/octet-stream');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; sandbox");
        $response->headers->set('Cache-Control', 'private, max-age=600');
        $ascii = (string) preg_replace('/[^\x20-\x7E]/', '_', $version->getFileName());
        $response->setContentDisposition($inline ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT, $version->getFileName(), str_replace(['/', '\\', '%'], '_', $ascii));

        return $response;
    }

    private function copyToTemp(string $path): string
    {
        $temp = (string) tempnam(sys_get_temp_dir(), 'docv');
        copy($path, $temp);

        return $temp;
    }

    /** @return array<string, mixed> */
    private function folderJson(Folder $folder, User $me): array
    {
        return [
            'id' => (string) $folder->getId(),
            'name' => $folder->getName(),
            'description' => $folder->getDescription(),
            'parentId' => null === $folder->getParent() ? null : (string) $folder->getParent()->getId(),
            'private' => $folder->isPrivate(),
            'owner' => null === $folder->getOwner() ? null : self::person($folder->getOwner()),
            'manageable' => $this->canManageFolder($folder, $me),
            'systemKey' => $folder->getSystemKey(),
        ];
    }

    /** @return array<string, mixed> */
    private function documentJson(Document $document, User $me, bool $details = false): array
    {
        $current = $document->current();
        $json = [
            'id' => (string) $document->getId(),
            'name' => $document->getName(),
            'fileName' => $current?->getFileName(),
            'mimeType' => $document->getMimeType(),
            'size' => $document->getSize(),
            'previewable' => in_array($document->getMimeType(), DocumentStorage::INLINE_TYPES, true),
            'image' => str_starts_with($document->getMimeType(), 'image/') && in_array($document->getMimeType(), DocumentStorage::INLINE_TYPES, true),
            'tags' => $document->getTags(),
            'folderId' => (string) $document->getFolder()->getId(),
            'folderName' => $document->getFolder()->getName(),
            'owner' => null === $document->getOwner() ? null : self::person($document->getOwner()),
            'mine' => $document->getOwner()?->getId() === $me->getId(),
            'version' => $document->getVersionCount(),
            'archived' => $document->isArchived(),
            'updatedAt' => $document->getUpdatedAt()?->format(\DATE_ATOM),
            'createdAt' => $document->getCreatedAt()?->format(\DATE_ATOM),
            'record' => null === $document->getRecordKey() ? null : ['key' => $document->getRecordKey(), 'id' => $document->getRecordId(), 'label' => $document->getRecordLabel(), 'route' => '/'.str_replace(':', '/', $document->getRecordKey()).'/'.$document->getRecordId()],
        ];
        if ($details) {
            $json['description'] = $document->getDescription();
            $json['versions'] = array_values(array_map(static fn (DocumentVersion $v) => [
                'number' => $v->getNumber(),
                'fileName' => $v->getFileName(),
                'mimeType' => $v->getMimeType(),
                'size' => $v->getSize(),
                'sha256' => $v->getSha256(),
                'comment' => $v->getComment(),
                'uploadedBy' => null === $v->getUploadedBy() ? null : self::person($v->getUploadedBy()),
                'createdAt' => $v->getCreatedAt()?->format(\DATE_ATOM),
            ], $document->getVersions()->toArray()));
            usort($json['versions'], static fn (array $a, array $b) => $b['number'] <=> $a['number']);
        }

        return $json;
    }

    /** @return array<string, mixed> */
    private function shareJson(ShareLink $share): array
    {
        $today = new \DateTimeImmutable('today');

        return [
            'id' => (string) $share->getId(),
            'expiresAt' => $share->getExpiresAt()->format('Y-m-d'),
            'revoked' => null !== $share->getRevokedAt(),
            'active' => $share->isUsable($today),
            'downloads' => $share->getDownloads(),
            'lastDownloadAt' => $share->getLastDownloadAt()?->format(\DATE_ATOM),
            'note' => $share->getNote(),
            'createdAt' => $share->getCreatedAt()?->format(\DATE_ATOM),
        ];
    }

    private function refuse(string $key, string $field, int $status = Response::HTTP_UNPROCESSABLE_ENTITY): Response
    {
        $message = $this->getTranslator()->trans($key, ['%max%' => DocumentStorage::MAX_FILES, '%days%' => self::MAX_SHARE_DAYS], 'validators');

        return $this->json(['title' => $message, 'violations' => [$field => [$message]]], $status);
    }

    /** @return array{id: string, name: string, initials: string} */
    private static function person(User $user): array
    {
        $name = trim($user->getFirstName().' '.$user->getLastName()) ?: (string) $user->getUsername();
        $parts = preg_split('/\s+/u', $name) ?: [];

        return ['id' => (string) $user->getId(), 'name' => $name, 'initials' => mb_strtoupper(implode('', array_map(static fn (string $p) => mb_substr($p, 0, 1), array_slice($parts, 0, 2)))), 'photo' => $user->getPhoto()];
    }
}
