<?php

declare(strict_types=1);

namespace App\Command;

use App\Core\Maintenance\MaintenanceRuns;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;

/**
 * Joue une opération d'entretien préparée par l'écran Maintenance : ses
 * étapes une à une, journal et état écrits au fil de l'eau. Arrêt à la
 * première étape en échec.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(name: 'erpagile:maintenance:run', description: 'Joue une opération préparée depuis l\'écran Maintenance', hidden: true)]
class MaintenanceRunCommand extends Command
{
    public function __construct(
        private readonly MaintenanceRuns $runs,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('id', InputArgument::REQUIRED, 'Identifiant de l\'exécution');
    }

    /**
     * Commande telle qu'on la taperait dans le dossier du projet.
     *
     * @param list<string> $argv
     */
    private function display(array $argv): string
    {
        if (preg_match('/^php/', basename($argv[0]))) {
            $argv = array_slice($argv, 1);
        }
        $argv = array_map(fn (string $a) => str_starts_with($a, $this->projectDir.'/') ? substr($a, strlen($this->projectDir) + 1) : $a, $argv);

        return implode(' ', array_map(static fn (string $a) => preg_match('/[\s"\'$]/', $a) ? escapeshellarg($a) : $a, $argv));
    }

    /**
     * Environnement des étapes. Le dossier du projet appartient souvent à un
     * autre utilisateur que celui de PHP (dossier partagé avec l'ordinateur
     * dans un conteneur) : git le refuserait (« dubious ownership »). Il lui est
     * déclaré sûr pour ces commandes seulement, sans toucher la configuration
     * du serveur. Aucune question au terminal : une étape ne doit jamais attendre.
     *
     * @return array<string, string>
     */
    private function environment(): array
    {
        return [
            'COMPOSER_ALLOW_SUPERUSER' => '1',
            'GIT_TERMINAL_PROMPT' => '0',
            'GIT_CONFIG_COUNT' => '1',
            'GIT_CONFIG_KEY_0' => 'safe.directory',
            'GIT_CONFIG_VALUE_0' => $this->projectDir,
        ];
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $run = $this->runs->find((string) $input->getArgument('id'));
        if (null === $run || 'pending' !== $run['state']) {
            $output->writeln('<error>Exécution introuvable ou déjà jouée.</error>');

            return Command::FAILURE;
        }
        $log = $this->runs->logPath((string) $run['id']);
        $write = static function (string $text) use ($log, $output): void {
            file_put_contents($log, $text, FILE_APPEND);
            $output->write($text);
        };

        $run['state'] = 'running';
        $run['startedAt'] = (new \DateTimeImmutable())->format(\DATE_ATOM);
        $this->runs->save($run);
        $failed = false;
        $cacheCleared = false;

        foreach ($run['steps'] as $i => $step) {
            if ($failed) {
                $run['steps'][$i]['state'] = 'skipped';
                continue;
            }
            $run['steps'][$i]['state'] = 'running';
            $run['steps'][$i]['startedAt'] = (new \DateTimeImmutable())->format(\DATE_ATOM);
            $this->runs->save($run);
            $write(sprintf("\n▶ %s\n$ %s\n", $step['title'] ?? strtr($step['label'], $step['args'] ?? []), $this->display($step['argv'])));

            $process = new Process($step['argv'], $this->projectDir, $this->environment());
            $process->setTimeout(3600);
            try {
                $code = $process->run(static fn (string $type, string $buffer) => $write($buffer));
            } catch (\Throwable $e) {
                $write($e->getMessage()."\n");
                $code = 1;
            }
            $run['steps'][$i]['exitCode'] = $code;
            $run['steps'][$i]['state'] = 0 === $code ? 'done' : 'failed';
            $run['steps'][$i]['finishedAt'] = (new \DateTimeImmutable())->format(\DATE_ATOM);
            $failed = 0 !== $code;
            if ($failed && isset($step['hintText'])) {
                $write(sprintf("\n→ %s\n", $step['hintText']));
            }
            $cacheCleared = $cacheCleared || in_array('cache:clear', $step['argv'], true);
            $this->runs->save($run);
        }

        $run['state'] = $failed ? 'failed' : 'done';
        $run['finishedAt'] = (new \DateTimeImmutable())->format(\DATE_ATOM);
        $this->runs->save($run);
        $write(sprintf("\n%s %s\n", $failed ? '✗' : '✓', $run['texts'][$failed ? 'failed' : 'done'] ?? ''));

        // Le cache vient d'être reconstruit : ce processus ne doit plus rien
        // charger de l'ancien (écouteurs de fin de commande compris).
        if ($cacheCleared) {
            exit($failed ? Command::FAILURE : Command::SUCCESS);
        }

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
