<?php

declare(strict_types=1);

namespace App\Core\Module;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Après l'installation, la mise à jour ou la désinstallation d'un module, le
 * cache de Symfony (routes, services, mapping Doctrine) doit être reconstruit :
 * en production, il ne voit pas seul les fichiers ajoutés.
 *
 * Fait en fin de requête, une fois la réponse envoyée : le dossier de cache est
 * renommé d'un coup (les requêtes en cours gardent le leur), puis supprimé ; la
 * requête suivante reconstruit un cache neuf. L'OPcache est vidé aussi.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class CacheReset implements EventSubscriberInterface
{
    private bool $scheduled = false;

    public function __construct(
        #[Autowire('%kernel.cache_dir%')] private readonly string $cacheDir,
        #[Autowire('%kernel.environment%')] private readonly string $environment,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // En dernier : les autres écouteurs chargent encore des services du cache.
        return [KernelEvents::TERMINATE => ['onTerminate', -4096], 'console.terminate' => ['onTerminate', -4096]];
    }

    public function schedule(): void
    {
        $this->scheduled = true;
    }

    public function isScheduled(): bool
    {
        return $this->scheduled;
    }

    public function onTerminate(): void
    {
        if (!$this->scheduled || 'test' === $this->environment) {
            return;
        }
        $this->scheduled = false;
        $this->reset();
    }

    public function reset(): void
    {
        $fs = new Filesystem();
        $dir = rtrim($this->cacheDir, '/');
        if (is_dir($dir)) {
            $old = $dir.'.old-'.bin2hex(random_bytes(4));
            if (@rename($dir, $old)) {
                $fs->remove($old);
            }
        }
        // Restes d'un renommage précédent interrompu.
        $fs->remove(glob($dir.'.old-*') ?: []);
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }
}
