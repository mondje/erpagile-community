<?php

declare(strict_types=1);

namespace App\Modules\Documents\Application;

use App\Modules\Documents\Domain\Entity\DocumentVersion;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Fichiers des documents : rangés sous `uploads/private/documents/AAAA/MM/`
 * avec un nom tiré au hasard, jamais servis par le serveur web (nginx refuse
 * `/uploads/private/`), lus par l'API après contrôle des droits. Le type est
 * relu dans le contenu ; seuls images sûres et PDF s'affichent dans le
 * navigateur, le reste se télécharge.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class DocumentStorage
{
    public const MAX_FILE = 50 * 1024 * 1024;
    public const MAX_FILES = 20;
    public const INLINE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'application/pdf'];

    private readonly string $root;
    private readonly Filesystem $fs;

    public function __construct(#[Autowire('%app.uploads_path%')] string $uploadsPath)
    {
        $this->root = rtrim($uploadsPath, '/').'/private/documents';
        $this->fs = new Filesystem();
    }

    /** Clé de refus (validators) ou null. */
    public function refusal(UploadedFile $file): ?string
    {
        if (!$file->isValid()) {
            return \UPLOAD_ERR_INI_SIZE === $file->getError() || \UPLOAD_ERR_FORM_SIZE === $file->getError() ? 'documents.file.too_large' : 'documents.file.invalid';
        }
        $size = (int) $file->getSize();
        if ($size <= 0) {
            return 'documents.file.invalid';
        }

        return $size > self::MAX_FILE ? 'documents.file.too_large' : null;
    }

    public function store(UploadedFile $file): DocumentVersion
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
        $sha = (string) hash_file('sha256', $file->getPathname());
        $file->move($this->root.'/'.$folder, $name);

        return new DocumentVersion(self::cleanName($file->getClientOriginalName()), mb_substr($mime, 0, 120), $size, $folder.'/'.$name, $sha);
    }

    public function absolutePath(DocumentVersion $version): ?string
    {
        $path = $this->root.'/'.$version->getPath();

        return '' === $version->getPath() || str_contains($version->getPath(), '..') || !is_file($path) ? null : $path;
    }

    public function remove(DocumentVersion $version): void
    {
        if ('' !== $version->getPath() && !str_contains($version->getPath(), '..')) {
            $this->fs->remove($this->root.'/'.$version->getPath());
        }
    }

    /** Nom de fichier sans caractère de contrôle ni séparateur de chemin. */
    public static function cleanName(string $name): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '_', $name));

        return mb_substr('' === $name || '.' === $name || '..' === $name ? 'fichier' : $name, 0, 200);
    }

    /** Nom affiché d'un nouveau document : le nom du fichier sans son extension. */
    public static function title(string $fileName): string
    {
        $base = pathinfo($fileName, PATHINFO_FILENAME);

        return mb_substr('' !== trim($base) ? trim($base) : $fileName, 0, 200);
    }
}
