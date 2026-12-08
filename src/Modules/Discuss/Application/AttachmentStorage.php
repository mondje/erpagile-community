<?php

declare(strict_types=1);

namespace App\Modules\Discuss\Application;

use App\Modules\Discuss\Domain\Entity\Attachment;
use App\Modules\Discuss\Domain\Enum\AttachmentKind;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Fichiers de la discussion : rangés sous `uploads/private/discuss/AAAA/MM/`
 * avec un nom tiré au hasard (jamais celui de l'utilisateur), donc compris dans
 * les sauvegardes mais jamais servis tels quels : la lecture passe par l'API
 * et vérifie que le lecteur est membre de la conversation.
 *
 * Contrôles : taille (25 Mo par fichier, 10 Mo par note vocale), type d'une
 * note vocale (audio/*). Une image n'est reconnue comme telle que pour les
 * formats affichés sans risque (PNG, JPEG, GIF, WebP) ; le reste est un
 * document, toujours téléchargé, jamais affiché par le navigateur.
 *
 * Refus = clé de traduction (domaine validators).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class AttachmentStorage
{
    public const MAX_FILE = 25 * 1024 * 1024;
    public const MAX_VOICE = 10 * 1024 * 1024;
    public const MAX_FILES = 10;
    public const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    private readonly string $root;
    private readonly Filesystem $fs;

    public function __construct(#[Autowire('%app.uploads_path%')] string $uploadsPath)
    {
        $this->root = rtrim($uploadsPath, '/').'/private/discuss';
        $this->fs = new Filesystem();
    }

    /** Vérifie un envoi avant tout enregistrement ; null si accepté. */
    public function refusal(UploadedFile $file, bool $voice): ?string
    {
        if (!$file->isValid()) {
            return \UPLOAD_ERR_INI_SIZE === $file->getError() || \UPLOAD_ERR_FORM_SIZE === $file->getError() ? 'discuss.file.too_large' : 'discuss.file.invalid';
        }
        $size = (int) $file->getSize();
        if ($size <= 0) {
            return 'discuss.file.empty';
        }
        if ($size > ($voice ? self::MAX_VOICE : self::MAX_FILE)) {
            return $voice ? 'discuss.voice.too_large' : 'discuss.file.too_large';
        }
        if ($voice && !str_starts_with($this->mime($file), 'audio/')) {
            return 'discuss.voice.invalid';
        }

        return null;
    }

    public function store(UploadedFile $file, bool $voice, ?int $duration = null): Attachment
    {
        $mime = $this->mime($file);
        $kind = $voice ? AttachmentKind::VOICE : (in_array($mime, self::IMAGE_TYPES, true) ? AttachmentKind::IMAGE : AttachmentKind::FILE);
        $relative = date('Y/m').'/'.bin2hex(random_bytes(16));
        $this->fs->mkdir($this->root.'/'.date('Y/m'), 0750);
        // Hébergement Apache : le dossier privé se protège lui-même (nginx a sa règle).
        $guard = \dirname($this->root).'/.htaccess';
        if (!is_file($guard)) {
            $this->fs->dumpFile($guard, "Require all denied\n");
        }
        $size = (int) $file->getSize();
        $file->move($this->root.'/'.date('Y/m'), basename($relative));

        return (new Attachment())
            ->setKind($kind)
            ->setName(self::cleanName($file->getClientOriginalName(), $voice))
            ->setMimeType(mb_substr($mime, 0, 120))
            ->setSize($size)
            ->setPath($relative)
            ->setDuration($voice ? max(0, min(3600, (int) $duration)) : null);
    }

    /** Copie d'une pièce jointe pour un message transféré (fichier dupliqué : chaque message garde le sien). */
    public function duplicate(Attachment $attachment): Attachment
    {
        $source = $this->absolutePath($attachment);
        $relative = date('Y/m').'/'.bin2hex(random_bytes(16));
        $this->fs->mkdir($this->root.'/'.date('Y/m'), 0750);
        $this->fs->copy($source, $this->root.'/'.$relative);

        return (new Attachment())
            ->setKind($attachment->getKind())
            ->setName($attachment->getName())
            ->setMimeType($attachment->getMimeType())
            ->setSize($attachment->getSize())
            ->setPath($relative)
            ->setDuration($attachment->getDuration());
    }

    public function absolutePath(Attachment $attachment): string
    {
        $path = $this->root.'/'.$attachment->getPath();
        // Le chemin vient de la base, écrit par store() : on refuse tout de même une remontée.
        if (str_contains($attachment->getPath(), '..') || !is_file($path)) {
            throw new \RuntimeException('discuss.file.missing');
        }

        return $path;
    }

    public function remove(Attachment $attachment): void
    {
        if ('' !== $attachment->getPath() && !str_contains($attachment->getPath(), '..')) {
            $this->fs->remove($this->root.'/'.$attachment->getPath());
        }
    }

    /** Type lu dans le contenu du fichier, pas dans ce qu'annonce le navigateur. */
    private function mime(UploadedFile $file): string
    {
        $guessed = $file->getMimeType();
        if (null === $guessed || 'application/octet-stream' === $guessed) {
            $guessed = $file->getClientMimeType() ?: 'application/octet-stream';
            // Un type annoncé par le client ne fait jamais une image affichée.
            if (in_array($guessed, self::IMAGE_TYPES, true)) {
                $guessed = 'application/octet-stream';
            }
        }
        // Les enregistreurs des navigateurs écrivent du WebM ou de l'Ogg reconnus « video/… ».
        if (in_array($guessed, ['video/webm', 'video/ogg'], true) && str_starts_with((string) $file->getClientMimeType(), 'audio/')) {
            $guessed = (string) $file->getClientMimeType();
        }

        return $guessed;
    }

    private static function cleanName(string $name, bool $voice): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '_', $name));
        if ('' === $name || '.' === $name || '..' === $name) {
            $name = $voice ? 'note-vocale' : 'fichier';
        }

        return mb_substr($name, 0, 200);
    }
}
