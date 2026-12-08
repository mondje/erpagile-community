<?php

declare(strict_types=1);

namespace App\Tests\Functional\Crm;

use App\Entity\Company;
use App\Modules\CRM\Domain\Entity\ActivityType;
use App\Tests\Functional\ApiTestCase;

/**
 * Une société créée après l'installation reçoit ses types d'activité : sans
 * eux, le champ « Type » (obligatoire) des activités du CRM restait vide et
 * aucune activité ne pouvait être créée.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ActivityTypesTest extends ApiTestCase
{
    public function testUneNouvelleSocieteALesTypesDActivite(): void
    {
        $uid = bin2hex(random_bytes(3));
        $this->request('POST', '/api/companies/create', ['name' => 'Filiale '.$uid, 'countryCode' => 'CI', 'currency' => 'XOF', 'address' => 'Abidjan']);
        self::assertContains($this->status(), [200, 201]);
        $id = $this->json()['id'];

        $em = static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class);
        $company = $em->find(Company::class, $id);
        $creator = $em->find(\App\Entity\User::class, $this->admin->getId());
        self::assertTrue($creator->isAuthorizedForCompany($company), 'Qui crée une société y a accès');
        self::assertSame((string) $this->company->getId(), (string) $creator->getDefaultCompany()?->getId(), 'Sa société par défaut ne change pas');
        $names = array_map(static fn (ActivityType $t) => $t->getName(), $em->getRepository(ActivityType::class)->findBy(['company' => $company]));
        sort($names);
        self::assertSame(['Appel téléphonique', 'Email', 'Relance', 'Réunion', 'Tâche'], $names);
    }
}
