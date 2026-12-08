<?php

declare(strict_types=1);

namespace App\Core\Schedule;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Tâche automatique du serveur, jouée par le planificateur
 * (`erpagile:scheduler:work` dans le conteneur `scheduler`, ou
 * `erpagile:scheduler:run` chaque minute par cron). Un module déclare les
 * siennes en implémentant cette interface : elles sont découvertes seules.
 * Libellé et description : domaine de traduction `schedule`, clés
 * `job.<nom>.label` et `job.<nom>.help`.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AutoconfigureTag(self::TAG)]
interface ScheduledJob
{
    public const TAG = 'erpagile.scheduled_job';

    /** Identifiant stable : `module.action` (ex. `maintenance.preventive`). */
    public function name(): string;

    /** Module requis (installé, et licence en écriture) ; null pour le socle. */
    public function module(): ?string;

    /** Fréquence par défaut (voir ScheduleRule). */
    public function defaultRule(): string;

    /** Active à l'installation ? Une tâche qui écrit aux clients part désactivée. */
    public function enabledByDefault(): bool;

    /**
     * Réglages proposés à l'administrateur, nombres entiers bornés :
     * `[nom => ['default' => 7, 'min' => 0, 'max' => 90]]` (libellé
     * `job.<nom>.option.<réglage>`).
     *
     * @return array<string, array{default: int, min: int, max: int}>
     */
    public function options(): array;

    /** @param array<string, int> $options réglages validés */
    public function run(\DateTimeImmutable $now, array $options): JobResult;
}
