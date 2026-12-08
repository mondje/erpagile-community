<?php

declare(strict_types=1);

namespace App\Core\Chatter;

use App\Entity\RecordAttachment;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Pièces jointes du fil d'activité : rangées sous `uploads/private/records/`
 * avec un nom tiré au hasard, jamais servies telles quelles (lecture par
 * l'API, après contrôle de l'accès à la fiche). Une image n'est affichée que
 * pour les formats sûrs ; le reste se télécharge.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ChatterFiles
{
    public const MAX_FILE = 25 * 1024 * 1024;
    public const MAX_FILES = 10;
    public const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    private readonly string $root;
    private readonly Filesystem $fs;

    public function __construct(#[Autowire('%app.uploads_path%')] string $uploadsPath)
    {
        $this->root = rtrim($uploadsPath, '/').'/private/records';
        $this->fs = new Filesystem();
    }

    /** Clé de refus (validators) ou null. */
    public function refusal(UploadedFile $file): ?string
    {
        if (!$file->isValid()) {
            return \UPLOAD_ERR_INI_SIZE === $file->getError() || \UPLOAD_ERR_FORM_SIZE === $file->getError() ? 'chatter.file.too_large' : 'chatter.file.invalid';
        }
        $size = (int) $file->getSize();
        if ($size <= 0) {
            return 'chatter.file.invalid';
        }

        return $size > self::MAX_FILE ? 'chatter.file.too_large' : null;
    }

    public function store(UploadedFile $file): RecordAttachment
    {
        $mime = $file->getMimeType() ?: 'application/octet-stream';
        $folder = date('Y/m');
        $name = bin2hex(random_bytes(16));
        $this->fs->mkdir($this->root.'/'.$folder, 0750);
        $guard = \dirname($this->root).'/.htaccess';
        if (!is_file($guard)) {
            $this->fs->dumpFile($guard, "Require all denied\n");
        }
        $size = (int) $file->getSize();
        $original = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '_', $file->getClientOriginalName()));
        $file->move($this->root.'/'.$folder, $name);

        return (new RecordAttachment())
            ->setName(mb_substr('' === $original || '.' === $original || '..' === $original ? 'fichier' : $original, 0, 200))
            ->setMimeType(mb_substr($mime, 0, 120))
            ->setSize($size)
            ->setPath($folder.'/'.$name)
            ->setImage(in_array($mime, self::IMAGE_TYPES, true));
    }

    public function absolutePath(RecordAttachment $attachment): ?string
    {
        $path = $this->root.'/'.$attachment->getPath();

        return str_contains($attachment->getPath(), '..') || !is_file($path) ? null : $path;
    }

    public function remove(RecordAttachment $attachment): void
    {
        if ('' !== $attachment->getPath() && !str_contains($attachment->getPath(), '..')) {
            $this->fs->remove($this->root.'/'.$attachment->getPath());
        }
    }
}
