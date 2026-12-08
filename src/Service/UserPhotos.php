<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Upload\ImageUpload;
use App\Entity\User;

/**
 * Photo de profil d'un compte : image PNG, JPEG ou WebP reçue en data URI
 * (2 Mo au plus), enregistrée dans /uploads/users ; `null` ou une chaîne
 * vide la retirent, le chemin actuel renvoyé tel quel ne change rien. La
 * photo reprise de la fiche d'employé n'est jamais effacée du disque : elle
 * appartient aux RH.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class UserPhotos
{
    public function __construct(private readonly ImageUpload $images)
    {
    }

    /**
     * Applique la photo envoyée ; renvoie le chemin de l'ancien fichier à
     * effacer une fois l'enregistrement fait.
     *
     * @throws \InvalidArgumentException image refusée (clé `upload.image.*`)
     */
    public function apply(User $user, mixed $photo): ?string
    {
        $current = $user->getProfilePicture();
        if (is_string($photo) && $photo === $current) {
            return null;
        }
        if (null === $photo || '' === $photo) {
            $user->setProfilePicture(null);

            return $this->ownFile($user, $current);
        }
        if (!ImageUpload::isDataUri($photo)) {
            throw new \InvalidArgumentException('upload.image.invalid');
        }
        $user->setProfilePicture($this->images->store($photo, 'users'));

        return $this->ownFile($user, $current);
    }

    public function remove(?string $path): void
    {
        $this->images->remove($path);
    }

    private function ownFile(User $user, ?string $path): ?string
    {
        return null !== $path && !str_starts_with($path, '/uploads/employees/') ? $path : null;
    }
}
