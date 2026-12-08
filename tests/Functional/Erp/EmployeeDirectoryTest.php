<?php

declare(strict_types=1);

namespace App\Tests\Functional\Erp;

use App\Core\View\ViewKit;
use App\Tests\Functional\ApiTestCase;

/**
 * Annuaire du personnel : photo de l'employé (moteur de ressources), organigramme
 * (managers, responsables de département, boucles) et vues en cartes.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class EmployeeDirectoryTest extends ApiTestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    private static function image(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 30, 120, 90));
        ob_start();
        imagejpeg($image);

        return 'data:image/jpeg;base64,'.base64_encode((string) ob_get_clean());
    }

    private function uploaded(?string $publicPath): string
    {
        self::assertIsString($publicPath);
        self::assertMatchesRegularExpression('#^/uploads/employees/[a-f0-9]+\.jpg$#', $publicPath);
        $file = static::getContainer()->getParameter('app.uploads_path').substr($publicPath, strlen('/uploads'));
        $this->files[] = $file;

        return $file;
    }

    private function department(string $name): string
    {
        return $this->createRecord('/api/departments', ['name' => $name, 'managerId' => (string) $this->admin->getId()]);
    }

    public function testLaPhotoSEnregistreSeRemplaceEtSeRetire(): void
    {
        $id = $this->createRecord('/api/hr/employees', ['firstName' => 'Aya', 'lastName' => 'Photo '.bin2hex(random_bytes(3)), 'contractType' => 'permanent', 'photo' => self::image(300, 375)]);
        $this->request('GET', '/api/hr/employees/'.$id);
        $first = $this->uploaded($this->json()['photo'] ?? null);
        self::assertFileExists($first);

        $this->request('PATCH', '/api/hr/employees/'.$id, ['photo' => self::image(400, 500)]);
        $this->assertStatus(200);
        $second = $this->uploaded($this->json()['photo'] ?? null);
        self::assertFileExists($second);
        self::assertFileDoesNotExist($first, 'L\'ancienne photo est supprimée');

        $this->request('PATCH', '/api/hr/employees/'.$id, ['photo' => 'data:text/html;base64,'.base64_encode('<script>alert(1)</script>')]);
        $this->assertStatus(400, 'Seules les images PNG ou JPEG sont acceptées');
        self::assertFileExists($second);

        $this->request('PATCH', '/api/hr/employees/'.$id, ['photo' => null]);
        $this->assertStatus(200);
        self::assertNull($this->json()['photo'] ?? null);
        self::assertFileDoesNotExist($second);
    }

    public function testOrganigrammeManagersResponsablesEtBoucles(): void
    {
        $uid = bin2hex(random_bytes(3));
        $department = $this->department('Organigramme '.$uid);
        $employee = fn (string $first, array $extra = []) => $this->createRecord('/api/hr/employees', ['firstName' => $first, 'lastName' => $uid, 'contractType' => 'permanent', 'departmentId' => $department] + $extra);

        // Le responsable du département est l'employé relié au compte manager du département.
        $head = $employee('Responsable', ['userId' => (string) $this->admin->getId()]);
        $deputy = $employee('Adjoint', ['managerId' => $head]);
        $agent = $employee('Agent', ['managerId' => $deputy]);
        $alone = $employee('Sans-manager');
        $gone = $employee('Parti', ['status' => 'terminated']);
        $underGone = $employee('Orphelin', ['managerId' => $gone]);

        $this->request('GET', '/api/hr/employees/org-chart?departmentId='.$department);
        $this->assertStatus(200);
        $nodes = array_column($this->json()['nodes'], null, 'id');

        self::assertArrayNotHasKey($gone, $nodes, 'Les employés partis n\'y figurent pas');
        self::assertCount(5, $nodes);
        self::assertNull($nodes[$head]['managerId']);
        self::assertTrue($nodes[$head]['departmentHead']);
        self::assertSame($head, $nodes[$deputy]['managerId']);
        self::assertSame($deputy, $nodes[$agent]['managerId']);
        self::assertSame($head, $nodes[$alone]['managerId'], 'Sans manager : rattaché au responsable du département');
        self::assertSame($head, $nodes[$underGone]['managerId'], 'Manager parti : rattaché au responsable');
        self::assertFalse($nodes[$agent]['departmentHead']);
        self::assertSame($department, $nodes[$agent]['department']['id']);

        // Boucle A → B → A : l'arbre reste fini.
        $a = $employee('Boucle-A');
        $b = $employee('Boucle-B', ['managerId' => $a]);
        $this->request('PATCH', '/api/hr/employees/'.$a, ['managerId' => $b]);
        $this->assertStatus(200);
        $this->request('PATCH', '/api/hr/employees/'.$head, ['managerId' => $a]);
        $this->request('GET', '/api/hr/employees/org-chart?departmentId='.$department);
        $parent = array_column($this->json()['nodes'], 'managerId', 'id');
        foreach (array_keys($parent) as $start) {
            $seen = [];
            for ($current = $start; null !== $current; $current = $parent[$current] ?? null) {
                self::assertArrayNotHasKey($current, $seen, 'Aucune boucle dans l\'organigramme');
                $seen[$current] = true;
            }
        }
        self::assertContains(null, $parent, 'Au moins une racine');
    }

    public function testLesVuesDuPersonnelSontDeclarees(): void
    {
        $this->request('GET', '/api/modules/hr/views/cards?resource=employees');
        $this->assertStatus(200);
        $cards = $this->json();
        self::assertSame('/api/hr/employees', $cards['endpoint']);
        self::assertSame('photo', $cards['schema']['cards']['imageField']);
        self::assertNotEmpty($cards['schema']['cards']['badge']['options'] ?? null, 'Libellés de l\'énumération fournis');
        $this->request('GET', '/api/modules/hr/views/orgchart?resource=employees');
        $this->assertStatus(200);
        self::assertSame('/api/hr/employees/org-chart', $this->json()['endpoint']);
        self::assertSame('managerId', $this->json()['schema']['orgchart']['parentField']);

        $types = [];
        foreach (ViewKit::resource(['resource' => 'r', 'endpoint' => '/api/r', 'perm' => 'r', 'title' => 'R', 'new' => 'N', 'columns' => [],
            'cards' => ['title' => 'name'], 'orgchart' => ['endpoint' => '/api/r/tree', 'parentField' => 'parentId', 'filters' => [['name' => 'x', 'type' => 'select']]],
            'image' => 'photo', 'documents' => [['label' => 'Fiche', 'endpoint' => '/api/r/{id}/pdf']], 'collectionDocuments' => [['label' => 'Tous', 'endpoint' => '/api/r/all']]]) as $view) {
            $types[$view['type']] = $view;
        }
        self::assertSame(['list', 'detail', 'cards', 'orgchart'], array_keys($types));
        self::assertSame('/api/r/tree', $types['orgchart']['endpoint']);
        self::assertSame(['parentField' => 'parentId'], $types['orgchart']['schema']['orgchart']);
        self::assertSame('photo', $types['detail']['schema']['imageField']);
        self::assertContains('/api/r/{id}/pdf', array_column($types['detail']['actions'], 'endpoint'));
        self::assertContains('/api/r/all', array_column($types['list']['actions'], 'endpoint'));
        self::assertContains('/api/r/all', array_column($types['cards']['actions'], 'endpoint'));
    }

    public function testLeBadgeNExistePlus(): void
    {
        $id = $this->createRecord('/api/hr/employees', ['firstName' => 'Sans', 'lastName' => 'Badge '.bin2hex(random_bytes(3)), 'contractType' => 'permanent']);
        $this->request('GET', '/api/hr/employees/'.$id.'/badge');
        self::assertSame(404, $this->status());
        $this->request('GET', '/api/modules/hr/views/detail?resource=employees');
        self::assertNotContains('Badge', array_column($this->json()['actions'] ?? [], 'label'));
    }
}
