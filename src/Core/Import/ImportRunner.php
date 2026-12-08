<?php

declare(strict_types=1);

namespace App\Core\Import;

use App\Core\Http\InternalRequest;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Exécute un import : chaque ligne passe par l'API du moteur, exactement
 * comme une saisie à l'écran (sous-requête de l'utilisateur connecté) :
 * mêmes droits, mêmes contrôles, mêmes numéros, même journal d'audit.
 *
 * Tout ou rien : l'import tourne dans une transaction, annulée à la moindre
 * ligne refusée (toutes les lignes sont tout de même vérifiées pour donner
 * la liste complète des erreurs) et toujours annulée pour une vérification.
 *
 * Plan d'import :
 *  - `fields` : champ => {column: n} (colonne du fichier) ou {value: "…"} (valeur fixe) ;
 *  - `lines` : idem pour les champs de ligne d'un document ; les lignes
 *    consécutives qui partagent la même `groupBy` (colonne) forment un document ;
 *  - `matchBy` : champ qui retrouve un enregistrement existant (mis à jour au lieu d'être créé) ;
 *  - `after` : action de fiche à jouer sur chaque enregistrement importé (validation…).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ImportRunner
{
    /** Erreurs gardées dans le compte rendu (au-delà, seul le nombre est donné). */
    private const MAX_ERRORS = 500;

    /** @var array<string, ?string|array{0: null, 1: string}> relations déjà retrouvées */
    private array $relations = [];

    public function __construct(
        private readonly InternalRequest $http,
        private readonly EntityManagerInterface $em,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @param array<string, mixed> $target catalogue (ImportCatalog)
     * @param array<string, mixed> $plan
     * @param list<list<string>>   $rows   lignes de données (sans l'en-tête), numérotées à partir de $firstRow
     *
     * @return array<string, mixed> compte rendu
     */
    public function run(array $target, array $plan, array $rows, bool $dryRun, int $firstRow = 2): array
    {
        set_time_limit(0);
        $this->relations = [];
        $fields = array_column($target['fields'], null, 'name');
        $lineFields = array_column($target['lines']['fields'] ?? [], null, 'name');
        $fieldPlan = self::cleanPlan($plan['fields'] ?? [], $fields);
        $linePlan = null !== $target['lines'] ? self::cleanPlan($plan['lines'] ?? [], $lineFields) : [];
        $groupBy = isset($plan['groupBy']) && is_numeric($plan['groupBy']) ? (int) $plan['groupBy'] : null;
        $matchBy = isset($plan['matchBy'], $fields[$plan['matchBy']]) ? (string) $plan['matchBy'] : null;
        $after = null;
        foreach ($target['actions'] as $action) {
            if (($plan['after'] ?? null) === $action['endpoint']) {
                $after = $action['endpoint'];
            }
        }

        $errors = [];
        $errorCount = 0;
        $created = $updated = $linesCreated = $actionsDone = 0;
        $stopped = null;
        $report = function (int $row, ?string $field, string $message, string $scope = 'fields') use (&$errors, &$errorCount, $fields, $lineFields, $fieldPlan, $linePlan): void {
            ++$errorCount;
            if (count($errors) >= self::MAX_ERRORS) {
                return;
            }
            $definitions = 'lines' === $scope ? $lineFields : $fields;
            $plan = 'lines' === $scope ? $linePlan : $fieldPlan;
            $errors[] = [
                'row' => $row,
                'field' => $field,
                'label' => null !== $field ? ($definitions[$field]['label'] ?? $field) : null,
                'column' => null !== $field && isset($plan[$field]['column']) ? $plan[$field]['column'] : null,
                'message' => $message,
            ];
        };

        // Champs obligatoires sans colonne ni valeur (ni défaut) : inutile d'aller plus loin.
        foreach ([[$fields, $fieldPlan, 'fields'], [$lineFields, $linePlan, 'lines']] as [$definitions, $mapped, $scope]) {
            if ('lines' === $scope && null === $target['lines']) {
                continue;
            }
            foreach ($definitions as $name => $definition) {
                if ($definition['required'] && !isset($mapped[$name]) && null === self::defaultValue($definition) && 'boolean' !== $definition['type']) {
                    $report(0, $name, $this->trans('import.field.unmapped', ['%field%' => $definition['label']]), $scope);
                }
            }
        }
        if (null !== $target['lines'] && [] !== $linePlan && null === $groupBy) {
            $report(0, null, $this->trans('import.group.missing'));
        }
        if ($errorCount > 0) {
            return self::result(false, $dryRun, 0, 0, 0, 0, count($rows), $errors, $errorCount, null);
        }

        // Documents : lignes consécutives de même clé (sans lignes : une ligne = un enregistrement).
        $groups = [];
        foreach ($rows as $index => $row) {
            $key = null !== $groupBy && [] !== $linePlan ? trim($row[$groupBy] ?? '') : (string) $index;
            if ('' === $key) {
                $key = '#'.$index;
            }
            $last = array_key_last($groups);
            if (null !== $last && $groups[$last]['key'] === $key) {
                $groups[$last]['rows'][$index] = $row;
            } else {
                $groups[] = ['key' => $key, 'rows' => [$index => $row]];
            }
        }

        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            foreach ($groups as $group) {
                $firstIndex = array_key_first($group['rows']);
                $rowNumber = $firstRow + $firstIndex;
                [$payload, $valueErrors] = $this->payload($fields, $fieldPlan, $group['rows'][$firstIndex]);
                foreach ($valueErrors as $field => $message) {
                    $report($rowNumber, $field, $message);
                }
                $lineRows = [];
                if ([] !== $linePlan) {
                    foreach ($group['rows'] as $index => $row) {
                        [$linePayload, $lineErrors] = $this->payload($lineFields, $linePlan, $row);
                        foreach ($lineErrors as $field => $message) {
                            $report($firstRow + $index, $field, $message, 'lines');
                        }
                        $lineRows[$index] = $linePayload;
                    }
                }
                if ([] !== $valueErrors || ($lineRows && $errorCount > 0 && self::hasErrorsFor($errors, $group['rows'], $firstRow))) {
                    continue;
                }

                // Mise à jour d'un enregistrement existant ?
                $existing = null;
                if (null !== $matchBy && isset($payload[$matchBy]) && '' !== (string) $payload[$matchBy]) {
                    [$existing, $matchError] = $this->lookup($target['endpoint'], (string) $payload[$matchBy], [$matchBy]);
                    if (null !== $matchError && 'not_found' !== $matchError) {
                        $report($rowNumber, $matchBy, $this->trans('import.match.'.$matchError, ['%value%' => (string) $payload[$matchBy]]));
                        continue;
                    }
                }

                $response = null === $existing
                    ? $this->call('POST', rtrim($target['endpoint'], '/').'/create', $payload)
                    : $this->call('PUT', rtrim($target['endpoint'], '/').'/'.$existing, $payload);
                if (!$this->em->isOpen()) {
                    $report($rowNumber, null, $this->message($response, $fields, $report, $rowNumber, true));
                    $stopped = $rowNumber;
                    break;
                }
                if ($response->getStatusCode() >= 300) {
                    $this->message($response, $fields, $report, $rowNumber);
                    continue;
                }
                $id = (string) (json_decode((string) $response->getContent(), true)['id'] ?? $existing ?? '');
                null === $existing ? ++$created : ++$updated;

                foreach ($lineRows as $index => $linePayload) {
                    $endpoint = str_replace('{id}', $id, (string) $target['lines']['createEndpoint']);
                    $lineResponse = $this->call('POST', $endpoint, $linePayload);
                    if (!$this->em->isOpen()) {
                        $report($firstRow + $index, null, $this->message($lineResponse, $lineFields, $report, $firstRow + $index, true, 'lines'));
                        $stopped = $firstRow + $index;
                        break 2;
                    }
                    if ($lineResponse->getStatusCode() >= 300) {
                        $this->message($lineResponse, $lineFields, $report, $firstRow + $index, false, 'lines');
                        continue;
                    }
                    ++$linesCreated;
                }

                if (null !== $after && 0 === $errorCount) {
                    $actionResponse = $this->call('POST', str_replace('{id}', $id, $after), []);
                    if (!$this->em->isOpen()) {
                        $report($rowNumber, null, $this->message($actionResponse, $fields, $report, $rowNumber, true));
                        $stopped = $rowNumber;
                        break;
                    }
                    if ($actionResponse->getStatusCode() >= 300) {
                        $this->message($actionResponse, $fields, $report, $rowNumber);
                        continue;
                    }
                    ++$actionsDone;
                }
            }
        } catch (\Throwable $e) {
            while ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $e;
        }

        // Une écriture annulée en interne (transaction imbriquée) rend tout l'import caduc.
        if ($connection->isTransactionActive() && $connection->isRollbackOnly() && 0 === $errorCount) {
            $report(0, null, $this->trans('import.stopped', ['%message%' => $this->trans('import.row.refused', ['%status%' => 500])]));
        }
        while ($connection->isTransactionActive()) {
            if ($dryRun || $errorCount > 0 || $connection->isRollbackOnly()) {
                $connection->rollBack();
            } else {
                $connection->commit();
            }
        }
        if ($dryRun || $errorCount > 0) {
            // Les entités créées puis annulées ne doivent pas rester dans l'unité de travail.
            $this->em->isOpen() && $this->em->clear();
        }

        $ok = 0 === $errorCount;

        return self::result($ok, $dryRun, $created, $updated, $linesCreated, $actionsDone, count($rows), $errors, $errorCount, $stopped);
    }

    /**
     * @param array<string, array<string, mixed>> $definitions
     * @param array<string, array<string, mixed>> $plan
     * @param list<string>                        $row
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private function payload(array $definitions, array $plan, array $row): array
    {
        $payload = [];
        $errors = [];
        foreach ($definitions as $name => $definition) {
            $raw = null;
            if (isset($plan[$name]['column'])) {
                $raw = (string) ($row[$plan[$name]['column']] ?? '');
            } elseif (isset($plan[$name]['value'])) {
                $raw = (string) $plan[$name]['value'];
            }
            if (null === $raw || '' === trim($raw)) {
                $default = self::defaultValue($definition);
                if (null !== $default) {
                    $payload[$name] = $default;
                } elseif ($definition['required'] && 'boolean' !== $definition['type'] && (isset($plan[$name]) || [] !== $plan)) {
                    $errors[$name] = $this->trans('import.value.required');
                }
                continue;
            }
            if ('relation' === $definition['type']) {
                [$id, $error] = $this->lookup((string) $definition['endpoint'], $raw, [(string) $definition['labelKey']]);
                if (null !== $error) {
                    $errors[$name] = $this->trans('import.relation.'.$error, ['%value%' => $raw]);
                    continue;
                }
                $payload[$name] = $id;
                continue;
            }
            [$value, $error] = ValueConverter::convert($definition, $raw);
            if (null !== $error) {
                $errors[$name] = $this->trans($error, ['%value%' => $raw]);
                continue;
            }
            $payload[$name] = $value;
        }

        return [$payload, $errors];
    }

    /**
     * Retrouve un enregistrement par son libellé, son code, sa référence… dans
     * la liste de l'API (recherche, puis lecture de la liste si la recherche ne
     * couvre pas ce champ). Une valeur qui désigne plusieurs enregistrements
     * est refusée plutôt que de choisir au hasard.
     *
     * @param list<string> $keys champs comparés en premier
     *
     * @return array{0: ?string, 1: ?string} [identifiant, null | 'not_found' | 'ambiguous']
     */
    private function lookup(string $endpoint, string $value, array $keys): array
    {
        $cacheKey = $endpoint."\0".implode(',', $keys)."\0".ValueConverter::normalize($value);
        if (isset($this->relations[$cacheKey])) {
            return $this->relations[$cacheKey];
        }
        if (\Symfony\Component\Uid\Uuid::isValid($value)) {
            return $this->relations[$cacheKey] = [$value, null];
        }

        $needle = ValueConverter::normalize($value);
        $fields = array_values(array_unique([...$keys, 'code', 'reference', 'sku', 'barcode', 'email', 'name', 'label', 'number']));
        $separator = str_contains($endpoint, '?') ? '&' : '?';
        foreach ([$separator.'q='.rawurlencode($value).'&limit=200', $separator.'limit=200'] as $query) {
            $response = $this->call('GET', $endpoint.$query, null);
            if ($response->getStatusCode() >= 300) {
                continue;
            }
            $data = json_decode((string) $response->getContent(), true);
            $items = is_array($data) ? ($data['data'] ?? (array_is_list($data) ? $data : [])) : [];
            // Par ordre de préférence des champs : le premier champ qui désigne exactement un enregistrement l'emporte.
            foreach ($fields as $field) {
                $matches = [];
                foreach ($items as $item) {
                    $candidate = is_array($item) ? ($item[$field] ?? null) : null;
                    if (is_scalar($candidate) && ValueConverter::normalize((string) $candidate) === $needle && isset($item['id'])) {
                        $matches[(string) $item['id']] = true;
                    }
                }
                if (1 === count($matches)) {
                    return $this->relations[$cacheKey] = [(string) array_key_first($matches), null];
                }
                if (count($matches) > 1) {
                    return $this->relations[$cacheKey] = [null, 'ambiguous'];
                }
            }
        }

        return $this->relations[$cacheKey] = [null, 'not_found'];
    }

    /** Sous-requête de l'utilisateur connecté, contrôlée comme une requête de l'écran. */
    private function call(string $method, string $uri, ?array $payload): Response
    {
        return $this->http->call($method, $uri, $payload);
    }

    /**
     * Rapporte le refus d'une sous-requête : violations par champ, sinon le titre.
     *
     * @param array<string, array<string, mixed>> $definitions
     */
    private function message(Response $response, array $definitions, callable $report, int $row, bool $returnOnly = false, string $scope = 'fields'): string
    {
        $data = json_decode((string) $response->getContent(), true);
        $data = is_array($data) ? $data : [];
        $general = (string) ($data['detail'] ?? $data['error'] ?? $data['title'] ?? $data['message'] ?? $this->trans('import.row.refused', ['%status%' => $response->getStatusCode()]));
        if ($returnOnly) {
            return $this->trans('import.stopped', ['%message%' => $general]);
        }
        $violations = $data['violations'] ?? null;
        if (is_array($violations) && [] !== $violations) {
            foreach ($violations as $field => $messages) {
                $field = (string) $field;
                $known = isset($definitions[$field]) ? $field : (isset($definitions[$field.'Id']) ? $field.'Id' : null);
                foreach ((array) $messages as $message) {
                    $report($row, $known, null === $known && !is_numeric($field) ? $field.' : '.$message : (string) $message, $scope);
                }
            }

            return $general;
        }
        $report($row, null, $general, $scope);

        return $general;
    }

    /**
     * @param array<string, mixed>                $plan
     * @param array<string, array<string, mixed>> $definitions
     *
     * @return array<string, array{column?: int, value?: string}>
     */
    private static function cleanPlan(array $plan, array $definitions): array
    {
        $clean = [];
        foreach ($plan as $name => $source) {
            if (!isset($definitions[$name]) || !is_array($source)) {
                continue;
            }
            if (isset($source['column']) && is_numeric($source['column']) && (int) $source['column'] >= 0) {
                $clean[$name] = ['column' => (int) $source['column']];
            } elseif (isset($source['value']) && is_scalar($source['value']) && '' !== trim((string) $source['value'])) {
                $clean[$name] = ['value' => (string) $source['value']];
            }
        }

        return $clean;
    }

    /** Valeur par défaut d'un champ du formulaire (« today », « this-month »…). */
    private static function defaultValue(array $definition): mixed
    {
        $default = $definition['default'] ?? null;
        $today = new \DateTimeImmutable('today');

        return match ($default) {
            null => 'date' === $definition['type'] && $definition['required'] ? $today->format('Y-m-d') : null,
            'today' => $today->format('Y-m-d'),
            'tomorrow' => $today->modify('+1 day')->format('Y-m-d'),
            'month-start' => $today->modify('first day of this month')->format('Y-m-d'),
            'month-end' => $today->modify('last day of this month')->format('Y-m-d'),
            'this-month' => $today->format('Y-m'),
            default => $default,
        };
    }

    /** @param array<int, list<string>> $rows */
    private static function hasErrorsFor(array $errors, array $rows, int $firstRow): bool
    {
        $numbers = array_map(static fn (int $index) => $firstRow + $index, array_keys($rows));
        foreach ($errors as $error) {
            if (in_array($error['row'], $numbers, true)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, mixed> */
    private static function result(bool $ok, bool $dryRun, int $created, int $updated, int $lines, int $actions, int $rows, array $errors, int $errorCount, ?int $stopped): array
    {
        return [
            'ok' => $ok,
            'dryRun' => $dryRun,
            'saved' => $ok && !$dryRun,
            'rows' => $rows,
            'created' => $created,
            'updated' => $updated,
            'lines' => $lines,
            'actions' => $actions,
            'errors' => $errors,
            'errorCount' => $errorCount,
            'stoppedAt' => $stopped,
        ];
    }

    private function trans(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'validators');
    }
}
