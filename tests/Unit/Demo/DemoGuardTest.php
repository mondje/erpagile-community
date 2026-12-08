<?php

declare(strict_types=1);

namespace App\Tests\Unit\Demo;

use App\Security\DemoGuard;
use PHPUnit\Framework\TestCase;

/**
 * Instance de démonstration publique : ce que les profils partagés ne peuvent
 * pas faire (comptes, serveur, emails vers une adresse saisie, fichiers).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class DemoGuardTest extends TestCase
{
    public function testRefuseComptesServeurEmailsEtFichiers(): void
    {
        foreach (['/api/me/2fa/setup', '/api/me/photo', '/api/users/abc/change-password', '/api/users/abc/access', '/api/companies/create', '/api/system/maintenance', '/api/licenses', '/api/modules/crm/install', '/api/accounting/invoices/x/send', '/api/accounting/invoices/x/remind', '/api/quotes/x/send', '/api/crm/portal-accesses/x/invite'] as $path) {
            self::assertTrue(DemoGuard::blocked($path, 'application/json', '{}'), $path);
        }
        self::assertTrue(DemoGuard::blocked('/api/documents/files', 'multipart/form-data; boundary=x', ''), 'Fichier déposé');
        self::assertTrue(DemoGuard::blocked('/api/hr/employees/x', 'application/json', '{"photo":"data:image/png;base64,iVBOR"}'), 'Image en data URI');
    }

    public function testLaisseTravaillerDansLesModules(): void
    {
        foreach (['/api/customers/create', '/api/accounting/invoices/x/post', '/api/restaurant/orders/x/send', '/api/retail/sales/x/pay', '/api/chatter/records/crm/customers/x/messages'] as $path) {
            self::assertFalse(DemoGuard::blocked($path, 'application/json', '{"name":"Client"}'), $path);
        }
    }
}
