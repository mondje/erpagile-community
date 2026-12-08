<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use PHPUnit\Framework\TestCase;

/**
 * Toute action d'écriture d'un module (POST, PUT, PATCH, DELETE) contrôle son
 * droit propre : denyAccessUnlessGranted, une transition du moteur de
 * ressources, ou une délégation (parent::…, méthode de la classe) qui le fait.
 *
 * Le plancher par module (ModuleAccessGuard) laisse passer en écriture un
 * utilisateur qui a reçu des droits fins : sans ce contrôle propre, une
 * permission accordée sur une ressource ouvrirait toutes les autres.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class WriteEndpointsTest extends TestCase
{
    /**
     * Connexion au portail client : appelée par un client encore anonyme (pas
     * un utilisateur de l'ERP). Demandes de lien limitées par adresse, réponse
     * identique que l'accès existe ou non, jetons à usage unique.
     */
    private const PUBLIC = ['PortalController.php::login', 'PortalController.php::session', 'PortalController.php::logout'];

    public function testChaqueActionDEcritureControleSonDroit(): void
    {
        $missing = [];
        $files = glob(\dirname(__DIR__, 3).'/src/Modules/*/UI/Controller/*.php') ?: [];
        self::assertNotEmpty($files);

        foreach ($files as $file) {
            $source = (string) file_get_contents($file);
            $methods = self::methods($source);

            preg_match_all('/#\[Route\((?<attr>.*)\)\]\n(?:\s*#\[.*\]\n)*\s*public function (?<name>\w+)\(/', $source, $routes, PREG_SET_ORDER);
            foreach ($routes as $route) {
                if (!preg_match("/methods:\s*\[[^\]]*'(POST|PUT|PATCH|DELETE)'/", $route['attr'])) {
                    continue;
                }
                if (!in_array(basename($file).'::'.$route['name'], self::PUBLIC, true) && !self::checks($route['name'], $methods)) {
                    $missing[] = basename($file).'::'.$route['name'];
                }
            }
        }

        self::assertSame([], $missing, 'Actions d\'écriture sans contrôle de droit');
    }

    /** @param array<string, string> $methods */
    private static function checks(string $name, array $methods, int $depth = 0): bool
    {
        $body = $methods[$name] ?? '';
        // Portail client : la session du client (`PortalAuth::authenticate`) tient lieu de droit, chaque rubrique ne sert que ses pièces.
        if (str_contains($body, 'denyAccessUnlessGranted(') || str_contains($body, '$this->transition(') || str_contains($body, '$this->auth->authenticate(') || preg_match('/parent::\w+\(/', $body)) {
            return true;
        }
        if ($depth > 2) {
            return false;
        }
        preg_match_all('/\$this->(\w+)\(/', $body, $calls);
        foreach (array_unique($calls[1]) as $call) {
            if ($call !== $name && isset($methods[$call]) && self::checks($call, $methods, $depth + 1)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, string> corps des méthodes, par nom */
    private static function methods(string $source): array
    {
        $out = [];
        preg_match_all('/(?:public|protected|private)(?: static)? function (\w+)\([^{]*\{/', $source, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as $i => [$header, $offset]) {
            $start = $offset + strlen($header);
            $depth = 1;
            $end = $start;
            $length = strlen($source);
            while ($depth > 0 && $end < $length) {
                $char = $source[$end];
                $depth += '{' === $char ? 1 : ('}' === $char ? -1 : 0);
                ++$end;
            }
            $out[$matches[1][$i][0]] = substr($source, $start, $end - $start);
        }

        return $out;
    }
}
