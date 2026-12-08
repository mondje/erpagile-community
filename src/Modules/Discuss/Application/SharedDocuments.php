<?php

declare(strict_types=1);

namespace App\Modules\Discuss\Application;

use App\Entity\Module;
use App\Entity\User;
use App\Modules\Documents\Application\DocumentStorage;
use App\Modules\Documents\Domain\Entity\Document;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Partage d'un document de la GED dans une conversation : la version en
 * cours est copiée en pièce jointe, si la personne voit ce document (module
 * installé, droit de lecture, société active, dossier non privé d'autrui).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class SharedDocuments
{
    public function __construct(
        private readonly AuthorizationCheckerInterface $auth,
        #[Autowire('%app.uploads_path%')] private readonly string $uploadsPath,
    ) {
    }

    /** Copie temporaire prête à ranger avec les pièces jointes, ou null si le document n'est pas accessible. */
    public function copy(string $documentId, User $me, Request $request, EntityManagerInterface $em): ?UploadedFile
    {
        if (!class_exists(Document::class) || null === $em->getRepository(Module::class)->findOneBy(['code' => 'documents', 'installed' => true, 'enabled' => true])) {
            return null;
        }
        if (!$this->auth->isGranted('view_documents', 'documents')) {
            return null;
        }
        $document = $em->getRepository(Document::class)->find($documentId);
        $company = $this->company($request, $me);
        if (!$document instanceof Document || null === $company || $document->getFolder()->getCompany()?->getId() !== $company) {
            return null;
        }
        if (!$me->isAdmin()) {
            for ($node = $document->getFolder(), $guard = 0; null !== $node && $guard < 64; $node = $node->getParent(), ++$guard) {
                if ($node->isPrivate() && $node->getOwner()?->getId() !== $me->getId()) {
                    return null;
                }
            }
        }
        $version = $document->current();
        $path = null === $version ? null : (new DocumentStorage($this->uploadsPath))->absolutePath($version);
        if (null === $path || !is_file($path) || filesize($path) > AttachmentStorage::MAX_FILE) {
            return null;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'dscdoc');
        if (false === $tmp || !copy($path, $tmp)) {
            return null;
        }

        return new UploadedFile($tmp, $version->getFileName(), $version->getMimeType(), null, true);
    }

    /** Société active : en-tête X-Company-ID si autorisée, sinon société par défaut. */
    private function company(Request $request, User $me): ?string
    {
        $requested = (string) ($request->headers->get('X-Company-ID') ?? $request->query->get('companyId', ''));
        foreach ($me->getAuthorizedCompanies() as $company) {
            if ((string) $company->getId() === $requested) {
                return $requested;
            }
        }

        return null === $me->getDefaultCompany() ? null : (string) $me->getDefaultCompany()->getId();
    }
}
