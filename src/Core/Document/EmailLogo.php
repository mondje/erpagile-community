<?php

declare(strict_types=1);

namespace App\Core\Document;

use App\Core\Upload\ImageUpload;
use App\Entity\Company;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;

/**
 * Logo de la société en tête des e-mails envoyés aux clients : joint au
 * message comme image intégrée (`cid:`), lue par toutes les messageries sans
 * aller chercher l'image sur le serveur de l'entreprise.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class EmailLogo
{
    public const CID = 'company-logo';

    public function __construct(private readonly ImageUpload $images)
    {
    }

    /** Joint le logo et renvoie l'adresse `cid:` à mettre dans le gabarit, ou null sans logo. */
    public function embed(TemplatedEmail $email, ?Company $company): ?string
    {
        $file = $this->images->path($company?->getLogo());
        $mime = null === $file ? '' : (string) (@getimagesize($file)['mime'] ?? '');
        if (!in_array($mime, ['image/png', 'image/jpeg'], true)) {
            return null;
        }
        $email->embedFromPath($file, self::CID, $mime);

        return 'cid:'.self::CID;
    }
}
