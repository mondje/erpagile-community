<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\ModuleView;

/**
 * Chaque formulaire déclaré par un module enregistre bien ce que l'utilisateur
 * saisit : on remplit tous les champs du descripteur comme le ferait l'écran,
 * on crée l'enregistrement, puis on le relit champ par champ.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class FormRoundTripTest extends ApiTestCase
{
    /** Formulaires qui ne créent pas une ressource du moteur (assistants, paramètres). */
    private const SKIPPED = [];

    /** Dates ramenées au mois par la règle métier (une campagne de paie couvre un mois). */
    private const MONTHLY = ['payroll/runs.periodStart'];

    public function testTousLesChampsDesFormulairesSontEnregistres(): void
    {
        $views = $this->em->getRepository(ModuleView::class)->findBy(['viewType' => 'form', 'enabled' => true]);
        self::assertNotEmpty($views);
        $problems = [];
        $checked = 0;
        $created = [];

        foreach ($views as $view) {
            $module = $view->getModule()->getCode();
            $resource = (string) $view->getResource();
            $key = $module.'/'.$resource;
            if (in_array($key, self::SKIPPED, true)) {
                continue;
            }
            $this->request('GET', "/api/modules/{$module}/views/form?resource={$resource}");
            if (200 !== $this->status()) {
                $problems[] = "{$key}: descripteur illisible ({$this->status()})";
                continue;
            }
            $descriptor = $this->json();
            $endpoint = explode('?', (string) $descriptor['endpoint'])[0];
            $fields = array_merge(...array_map(static fn (array $s): array => $s['fields'] ?? [], $descriptor['schema']['sections'] ?? []));

            [$payload, $expected] = $this->fill($fields);
            $this->request('POST', $endpoint.'/create', $payload);
            if ($this->businessRefusal()) {
                continue; // règle métier (doublon, chevauchement…) : refus motivé, champ par champ
            }
            if (201 !== $this->status()) {
                $problems[] = sprintf('%s: création refusée (%d) %s — %s', $key, $this->status(), substr((string) $this->client->getResponse()->getContent(), 0, 300), json_encode($payload));
                continue;
            }
            $id = (string) ($this->json()['id'] ?? '');
            $created[] = [$endpoint, $id];
            $this->request('GET', $endpoint.'/'.$id);
            $record = $this->json();
            $record = $record['data'] ?? $record;

            $this->compare($key.' [création]', $expected, $record, $problems, $checked);

            // Modification : d'autres valeurs, toutes relues à leur tour.
            [$payload, $expected] = $this->fill($fields, 2);
            $this->request('PUT', $endpoint.'/'.$id, $payload);
            if ($this->businessRefusal()) {
                continue;
            }
            if (!in_array($this->status(), [200, 204], true)) {
                $problems[] = sprintf('%s: modification refusée (%d) %s — %s', $key, $this->status(), substr((string) $this->client->getResponse()->getContent(), 0, 300), json_encode($payload));
                continue;
            }
            $this->request('GET', $endpoint.'/'.$id);
            $record = $this->json();
            $this->compare($key.' [modification]', $expected, $record['data'] ?? $record, $problems, $checked);
        }

        // Ménage : les autres tests lisent « le premier entrepôt », « le premier journal »…
        foreach (array_reverse($created) as [$endpoint, $id]) {
            $this->deleteRecord($endpoint, $id);
        }

        self::assertSame([], $problems, sprintf("%d champs vérifiés.\n%s", $checked, implode("\n", $problems)));
    }

    /**
     * @param array<string, array{0: mixed, 1: string}> $expected
     * @param array<string, mixed>                      $record
     * @param list<string>                              $problems
     */
    private function compare(string $key, array $expected, array $record, array &$problems, int &$checked): void
    {
        foreach ($expected as $name => [$sent, $type]) {
            ++$checked;
            if ('password' === $type) {
                continue; // jamais relu, par construction
            }
            $got = $this->read($record, $name);
            if (in_array(strtok($key, ' ').'.'.$name, self::MONTHLY, true)) {
                [$sent, $got, $type] = [substr((string) $sent, 0, 7), is_string($got) ? substr($got, 0, 7) : $got, 'text'];
            }
            if (!$this->same($sent, $got, $type)) {
                $problems[] = sprintf('%s.%s (%s): envoyé %s, relu %s', $key, $name, $type, json_encode($sent), json_encode($got));
            }
        }
    }

    /**
     * Valeur plausible pour chaque champ, différente des valeurs par défaut
     * pour qu'un champ ignoré se voie.
     *
     * @param list<array<string, mixed>> $fields
     *
     * @return array{0: array<string, mixed>, 1: array<string, array{0: mixed, 1: string}>}
     */
    private function fill(array $fields, int $round = 1): array
    {
        $uid = bin2hex(random_bytes(3));
        $second = 2 === $round;
        $payload = [];
        $expected = [];
        foreach ($fields as $field) {
            $name = (string) ($field['name'] ?? '');
            $type = (string) ($field['type'] ?? 'text');
            if ('' === $name || ($second && ($field['createOnly'] ?? false)) || ($field['readOnly'] ?? false) || in_array($type, ['image', 'file', 'parameters', 'brackets'], true) || isset($field['visibleWhen'])) {
                continue;
            }
            $value = match ($type) {
                'relation' => $this->firstId((string) ($field['endpoint'] ?? ''), $second),
                'multirelation' => array_values(array_filter([$this->firstId((string) ($field['endpoint'] ?? ''), $second)])),
                'weekdays' => $second ? '1' : '6,7',
                'select' => $this->option($field, $second),
                'number', 'currency' => isset($field['max']) ? max((float) ($field['min'] ?? 0), min($second ? 4 : 7, (float) $field['max'])) : ($second ? 9 : 7),
                'range', 'rating' => (int) ($field['max'] ?? 5) > 3 ? ($second ? 2 : 3) : 1,
                'date' => $this->date($name, $second),
                'datetime' => $second ? '2026-04-21T15:45' : '2026-03-16T09:30',
                'time' => $second ? '15:45' : '09:30',
                'boolean' => $second ? (bool) ($field['default'] ?? false) : !($field['default'] ?? false),
                'color' => $second ? '#993366' : '#336699',
                'email' => "audit-{$uid}@tests.local",
                'url' => 'https://example.org/'.$uid,
                'tel' => $this->phone(),
                'textarea' => 'Note '.$uid,
                default => $this->text($name, $uid),
            };
            if (null === $value) {
                continue;
            }
            $payload[$name] = $value;
            $expected[$name] = [$value, $type];
        }

        return [$payload, $expected];
    }

    private function text(string $name, string $uid): string
    {
        $lower = strtolower($name);

        return match (true) {
            str_contains($lower, 'email') => "audit-{$uid}@tests.local",
            str_contains($lower, 'phone') || str_contains($lower, 'mobile') => $this->phone(),
            str_contains($lower, 'password') => 'Audit-Mot-De-Passe-'.$uid.'!9',
            str_contains($lower, 'expr') => '1 > 0',
            str_contains($lower, 'url') || str_contains($lower, 'website') => 'https://example.org/'.$uid,
            str_contains($lower, 'iban') => 'CI93CI0080111301134291200589',
            str_contains($lower, 'code') || str_contains($lower, 'reference') || str_contains($lower, 'number') || str_contains($lower, 'sku') => strtoupper('A'.$uid),
            default => 'Audit '.$uid,
        };
    }

    /** Refus 400/409 expliqué à l'utilisateur (violations par champ ou message traduit), jamais une 500. */
    private function businessRefusal(): bool
    {
        $body = $this->json() ?? [];

        return in_array($this->status(), [400, 409], true)
            && (isset($body['violations']) || (isset($body['detail']) && !isset($body['trace'])));
    }

    private function phone(): string
    {
        return '+225 07 '.random_int(10, 99).' '.random_int(10, 99).' '.random_int(10, 99);
    }

    /** Dates cohérentes : une fin (end, due, expiry…) après un début. */
    private function date(string $name, bool $second): string
    {
        $late = (bool) preg_match('/end|due|expir|deadline|closing|until|to$|delivery|expected|availability/i', $name);
        $late = $late && !preg_match('/locked/i', $name);

        return match (true) {
            $late && $second => '2026-12-20',
            $late => '2026-11-30',
            $second => '2026-04-21',
            default => '2026-03-16',
        };
    }

    /** @param array<string, mixed> $field */
    private function option(array $field, bool $second = false): mixed
    {
        // Options : liste [{value, label}] ou dictionnaire valeur => libellé.
        $options = $field['options'] ?? [];
        $values = array_is_list($options)
            ? array_map(static fn ($o) => is_array($o) ? ($o['value'] ?? null) : $o, $options)
            : array_map('strval', array_keys($options));
        $values = array_values(array_filter($values, static fn ($v) => null !== $v && '' !== $v));
        if ([] === $values) {
            return null;
        }
        $different = array_values(array_filter($values, static fn ($v) => $v !== ($field['default'] ?? null)));

        return $second ? ($different[1] ?? $different[0] ?? $values[0]) : ($different[0] ?? $values[0]);
    }

    private function firstId(string $endpoint, bool $second = false): ?string
    {
        if ('' === $endpoint) {
            return null;
        }
        $this->request('GET', $endpoint.(str_contains($endpoint, '?') ? '&' : '?').'limit=2');
        $rows = $this->json()['data'] ?? $this->json() ?? [];
        $row = $second ? ($rows[1] ?? $rows[0] ?? null) : ($rows[0] ?? null);

        return isset($row['id']) ? (string) $row['id'] : null;
    }

    /** @param array<string, mixed> $record */
    private function read(array $record, string $name): mixed
    {
        if (array_key_exists($name, $record)) {
            return $record[$name];
        }
        if (str_ends_with($name, 'Id')) {
            $base = substr($name, 0, -2);
            $ref = $record[$base] ?? null;

            return is_array($ref) ? ($ref['id'] ?? null) : $ref;
        }
        $node = $record;
        foreach (explode('.', $name) as $part) {
            if (!is_array($node) || !array_key_exists($part, $node)) {
                return '∅';
            }
            $node = $node[$part];
        }

        return $node;
    }

    private function same(mixed $sent, mixed $got, string $type): bool
    {
        if (is_array($got) && isset($got['id'])) {
            $got = $got['id'];
        }
        if (is_array($got) && isset($got['value'])) {
            $got = $got['value'];
        }

        return match ($type) {
            'number', 'currency', 'range', 'rating' => is_numeric($got) && abs((float) $got - (float) $sent) < 0.0001,
            'date', 'datetime' => is_string($got) && str_starts_with(str_replace(' ', 'T', $got), str_replace(' ', 'T', (string) $sent)),
            'time' => is_string($got) && str_contains($got, (string) $sent),
            'boolean' => (bool) $got === $sent && null !== $got,
            'multirelation' => is_array($got) && array_values($got) === array_values((array) $sent),
            default => (string) $sent === (is_scalar($got) ? (string) $got : json_encode($got)),
        };
    }
}
