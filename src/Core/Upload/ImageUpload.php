<?php

declare(strict_types=1);

namespace App\Core\Upload;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Images déposées par les utilisateurs (logo de société…), reçues en « data
 * URI » depuis les formulaires : contrôlées (vraie image PNG, JPEG ou WebP,
 * 2 Mo au plus), enregistrées sous un nom aléatoire dans public/uploads.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ImageUpload
{
    public const TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
    public const MAX_BYTES = 2 * 1024 * 1024;

    public function __construct(#[Autowire('%app.uploads_path%')] private readonly string $uploadsPath)
    {
    }

    public static function isDataUri(mixed $value): bool
    {
        return is_string($value) && str_starts_with($value, 'data:image/');
    }

    /**
     * Enregistre l'image et renvoie son chemin public (/uploads/{dossier}/…).
     *
     * @throws \InvalidArgumentException image invalide, de type non accepté ou trop lourde
     * @throws \RuntimeException         dossier des fichiers déposés non accessible en écriture
     */
    public function store(string $dataUri, string $folder, ?array $types = null): string
    {
        if (!preg_match('#^data:(image/[a-z+]+);base64,(.+)$#s', $dataUri, $m)) {
            throw new \InvalidArgumentException('upload.image.invalid');
        }
        $bytes = base64_decode($m[2], true);
        if (false === $bytes || strlen($bytes) > self::MAX_BYTES) {
            throw new \InvalidArgumentException('upload.image.too_large');
        }
        $info = @getimagesizefromstring($bytes);
        $accepted = null === $types ? self::TYPES : array_intersect_key(self::TYPES, array_flip($types));
        $extension = false === $info ? null : ($accepted[(string) $info['mime']] ?? null);
        if (null === $extension) {
            throw new \InvalidArgumentException('upload.image.invalid');
        }

        $folder = trim(preg_replace('/[^a-z0-9_-]/', '', strtolower($folder)) ?: 'images', '/');
        $name = bin2hex(random_bytes(12)).'.'.$extension;
        try {
            (new Filesystem())->dumpFile($this->uploadsPath.'/'.$folder.'/'.$name, $bytes);
        } catch (IOException $e) {
            throw new \RuntimeException('upload.image.not_writable', 0, $e);
        }

        return '/uploads/'.$folder.'/'.$name;
    }

    /** Retire un fichier précédemment enregistré (chemin public). */
    public function remove(?string $publicPath): void
    {
        if (null === $publicPath || !str_starts_with($publicPath, '/uploads/') || str_contains($publicPath, '..')) {
            return;
        }
        (new Filesystem())->remove($this->uploadsPath.substr($publicPath, strlen('/uploads')));
    }

    /** Fichier sur disque d'un chemin public, s'il existe. */
    public function path(?string $publicPath): ?string
    {
        if (null === $publicPath || !str_starts_with($publicPath, '/uploads/') || str_contains($publicPath, '..')) {
            return null;
        }
        $file = $this->uploadsPath.substr($publicPath, strlen('/uploads'));

        return is_file($file) ? $file : null;
    }
}
