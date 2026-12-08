<?php

declare(strict_types=1);

namespace App\Core\Schedule\Job;

use App\Core\Demo\PublicDemo;
use App\Core\Schedule\JobResult;
use App\Core\Schedule\ScheduledJob;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Remise à zéro nocturne de l'instance de démonstration publique. La base est
 * remplacée : la remise à zéro tourne dans un processus détaché, hors du
 * passage du planificateur (qui écrit dans cette même base).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class DemoResetJob implements ScheduledJob
{
    public function __construct(
        private readonly PublicDemo $demo,
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
        #[Autowire('%kernel.environment%')] private readonly string $environment,
    ) {
    }

    public function name(): string
    {
        return 'demo.reset';
    }

    public function module(): ?string
    {
        return null;
    }

    public function defaultRule(): string
    {
        return 'daily:'.$this->demo->resetAt();
    }

    public function enabledByDefault(): bool
    {
        return $this->demo->enabled();
    }

    public function options(): array
    {
        return [];
    }

    public function run(\DateTimeImmutable $now, array $options): JobResult
    {
        if (!$this->demo->enabled() || null === $this->demo->password()) {
            return JobResult::skipped('demo.disabled');
        }
        if (!is_file($this->demo->baseArchive())) {
            return JobResult::error('demo base missing');
        }
        if ('test' !== $this->environment) {
            $php = (new PhpExecutableFinder())->find(false) ?: 'php';
            Process::fromShellCommandline(
                'command -v setsid >/dev/null 2>&1 && S=setsid || S=; nohup $S sh -c \'sleep 5; "$PHP" bin/console erpagile:demo:reset\' >>var/log/demo-reset.log 2>&1 &',
                $this->projectDir,
                ['PHP' => $php],
            )->run();
        }

        return JobResult::ok('demo.started');
    }
}
