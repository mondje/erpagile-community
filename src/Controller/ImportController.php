<?php

declare(strict_types=1);

namespace App\Controller;

use App\Audit\AuditTrail;
use App\Core\Export\Csv;
use App\Core\Import\ImportCatalog;
use App\Core\Import\ImportRunner;
use App\Core\Import\SpreadsheetReader;
use App\Shared\Enum\AuditAction;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Import de données (reprise de l'existant) : fichier CSV ou Excel lu par le
 * serveur, colonnes rapprochées des champs d'un formulaire du moteur par
 * l'utilisateur, vérification complète sans rien enregistrer, puis import en
 * tout ou rien. Chaque ligne passe par l'API du moteur (ImportRunner).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/import', name: 'import_')]
class ImportController extends AbstractController
{
    public function __construct(
        private readonly ImportCatalog $catalog,
        private readonly ImportRunner $runner,
        private readonly AuditTrail $audit,
    ) {
    }

    #[Route(path: '/targets', name: 'targets', methods: ['GET'])]
    public function targets(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('create_imports', 'admin');

        return $this->json(['data' => $this->catalog->targets($this->getUserOrThrow(), $request->getLocale(), $this->currentCompany($request, $em))]);
    }

    /** Lecture du fichier : lignes brutes, l'utilisateur dit ensuite si la première est un en-tête. */
    #[Route(path: '/parse', name: 'parse', methods: ['POST'])]
    public function parse(Request $request): Response
    {
        $this->denyAccessUnlessGranted('create_imports', 'admin');
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            return $this->json(['title' => $this->trans('import.file.missing')], 400);
        }
        try {
            $rows = SpreadsheetReader::read($file->getPathname(), $file->getClientOriginalName());
        } catch (\InvalidArgumentException $e) {
            return $this->json(['title' => $this->trans($e->getMessage(), ['%max%' => SpreadsheetReader::MAX_ROWS])], 400);
        }

        return $this->json(['fileName' => $file->getClientOriginalName(), 'rows' => $rows, 'total' => count($rows)]);
    }

    /** Vérification (`dryRun`, rien n'est enregistré) ou import, en tout ou rien. */
    #[Route(path: '/run', name: 'run', methods: ['POST'])]
    public function run(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('create_imports', 'admin');
        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || !is_string($data['target'] ?? null) || !is_array($data['plan'] ?? null) || !is_array($data['rows'] ?? null)) {
            return $this->json(['title' => $this->trans('import.request.invalid')], 400);
        }
        $rows = array_values(array_filter($data['rows'], 'is_array'));
        if ([] === $rows) {
            return $this->json(['title' => $this->trans('import.file.empty')], 400);
        }
        if (count($rows) > SpreadsheetReader::MAX_ROWS) {
            return $this->json(['title' => $this->trans('import.file.too_many_rows', ['%max%' => SpreadsheetReader::MAX_ROWS])], 400);
        }
        $rows = array_map(static fn (array $row) => array_map(static fn ($cell) => is_scalar($cell) ? (string) $cell : '', array_values($row)), $rows);

        $target = $this->catalog->find($this->getUserOrThrow(), $data['target'], $request->getLocale(), $this->currentCompany($request, $em));
        if (null === $target) {
            return $this->json(['title' => $this->trans('import.target.unknown')], 404);
        }
        $dryRun = (bool) ($data['dryRun'] ?? true);
        $firstRow = max(1, (int) ($data['firstRow'] ?? 2));

        $result = $this->runner->run($target, $data['plan'], $rows, $dryRun, $firstRow);

        if ($result['saved']) {
            $this->audit->record(AuditAction::IMPORT->value, $target['key'], null, sprintf('%s — %s', $target['moduleName'], $target['title']), [
                'file' => [null, is_string($data['fileName'] ?? null) ? mb_substr($data['fileName'], 0, 200) : null],
                'created' => [null, $result['created']],
                'updated' => [null, $result['updated']],
            ]);
        }

        return $this->json($result);
    }

    /** Modèle à remplir : une colonne par champ (obligatoire marqué « * »). */
    #[Route(path: '/template', name: 'template', methods: ['GET'])]
    public function template(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('create_imports', 'admin');
        $target = $this->catalog->find($this->getUserOrThrow(), (string) $request->query->get('target'), $request->getLocale(), $this->currentCompany($request, $em));
        if (null === $target) {
            return $this->json(['title' => $this->trans('import.target.unknown')], 404);
        }
        $headers = array_map(static fn (array $f) => $f['label'].($f['required'] ? ' *' : ''), $target['fields']);
        if (null !== $target['lines']) {
            $headers[] = $this->trans('import.template.group');
            foreach ($target['lines']['fields'] as $field) {
                $headers[] = $target['lines']['label'].' — '.$field['label'].($field['required'] ? ' *' : '');
            }
        }
        $name = (string) preg_replace('/[^a-z0-9]+/', '-', strtolower($target['module'].'-'.$target['resource']));

        return Csv::response('modele-import-'.$name.'.csv', $headers, []);
    }

    private function trans(string $key, array $parameters = []): string
    {
        return $this->getTranslator()->trans($key, $parameters, 'validators');
    }
}
