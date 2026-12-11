<?php

declare(strict_types=1);

namespace App\Tests\Unit\License;

use App\Core\License\LicenseToken;
use App\Core\Module\Package\PackageSignature;
use PHPUnit\Framework\TestCase;

/**
 * Contrat avec le Marketplace (erpagile-marketplace, docs/CONTRAT.md) : ces
 * octets sont produits par le Marketplace avec sa clé de test
 * (tests/Unit/ContractTest.php là-bas). L'ERP doit les accepter tels quels ;
 * si l'un des formats dérive, l'un des deux tests casse.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class MarketplaceContractTest extends TestCase
{
    private const PUBLIC_KEY = '3lfFlUh9+3W8urJ96+94bxuHUE2M1TBy6QikPdgkjCY=';
    private const LICENSE = 'EAL1.eyJpZCI6IkxJQy1DT05UUkFDVC0xIiwiaW5zdGFuY2UiOiIzZjBjNWQyZS04YTQxLTRjN2UtOWIxYS0yZDVlNmY3YThiOWMiLCJjdXN0b21lciI6IlNvY2nDqXTDqSBJdm9pcmllbm5lIGRlIE7DqWdvY2UiLCJpc3N1ZWRBdCI6IjIwMjYtMTAtMDYiLCJncmFjZURheXMiOjE1LCJtb2R1bGVzIjpbeyJjb2RlIjoiY3JtIiwiZXhwaXJlc0F0IjoiMjAyNy0wNC0wMSJ9LHsiY29kZSI6InBheXJvbGwiLCJleHBpcmVzQXQiOiIyMDI3LTEwLTA2In1dfQ.JGSyiZ-K2j23HzbOosulrc_ohw41e7bQi6hs3ZTXZSIm4N0c9rvgIDmQe-BpfV6yRcygponG6EgPpjjG6qtfCQ';
    private const OWNERSHIP_DATED = 'EAL1.eyJpZCI6IkxJQy1DT05UUkFDVC0yIiwiaW5zdGFuY2UiOiIzZjBjNWQyZS04YTQxLTRjN2UtOWIxYS0yZDVlNmY3YThiOWMiLCJjdXN0b21lciI6IkjDtHRlbCBMYWd1bmUiLCJpc3N1ZWRBdCI6IjIwMjYtMTAtMjkiLCJncmFjZURheXMiOjE1LCJtb2R1bGVzIjpbXSwib3duZXJzaGlwIjp7InVudGlsIjoiMjAyNy0wNi0zMCJ9fQ._-7JKzFUuFcIaLIKQipSdshUyxaVZysUmap3vyAvT7c0GXUnKolK3ZVaEzH9AWlpGRPIouO3jguNGssxjBlEBA';
    private const OWNERSHIP_PERPETUAL = 'EAL1.eyJpZCI6IkxJQy1DT05UUkFDVC0zIiwiaW5zdGFuY2UiOiIzZjBjNWQyZS04YTQxLTRjN2UtOWIxYS0yZDVlNmY3YThiOWMiLCJjdXN0b21lciI6IkjDtHRlbCBMYWd1bmUiLCJpc3N1ZWRBdCI6IjIwMjYtMTAtMjkiLCJncmFjZURheXMiOjE1LCJtb2R1bGVzIjpbeyJjb2RlIjoicGF5cm9sbCIsImV4cGlyZXNBdCI6IjIwMjctMTAtMDYifV0sIm93bmVyc2hpcCI6eyJ1bnRpbCI6bnVsbH19.XPo_pitdD9Y00KlEmBK4HjWpytzjK11-seYRachzt-BPrzD0IXWF6av6ocBgg5qGoxRDvgwiKv98qFKPGReeDw';
    private const TRIAL_RENEWABLE = 'EAL1.eyJpZCI6IkxJQy1DT05UUkFDVC00IiwiaW5zdGFuY2UiOiIzZjBjNWQyZS04YTQxLTRjN2UtOWIxYS0yZDVlNmY3YThiOWMiLCJjdXN0b21lciI6IkjDtHRlbCBMYWd1bmUiLCJpc3N1ZWRBdCI6IjIwMjYtMTAtMDYiLCJncmFjZURheXMiOjE1LCJtb2R1bGVzIjpbeyJjb2RlIjoiaG90ZWwiLCJleHBpcmVzQXQiOiIyMDI2LTExLTA1IiwidHJpYWwiOnRydWV9LHsiY29kZSI6InBheXJvbGwiLCJleHBpcmVzQXQiOiIyMDI3LTEwLTA2In1dLCJ2YWxpZFVudGlsIjoiMjAyNi0xMS0xMCJ9.Or-_DBeYxw98a4HaYa1d7WYHsGpmOaalGqsu3GwMDwvQB-TbIZa3CaZELS5QXPl3wQwEw7Ya2IObJ55lFYF4Bw';
    private const PACKAGE_SHA256 = 'bf79cb3bcc4cc78875404ba70306f017f3a3e3fefd0002e38daec5c8b1e9e82a';
    private const PACKAGE_SIGNATURE = 'eE218c5MbkawrbGid6ZN/dTT+pMmjJqfe+iQjKUA/X2P1rwWFPiIdzsTiUFdBDsc3uWTshpzQdfN92otT5/+DA==';

    public function testUneLicenceEmiseParLeMarketplaceSeRelit(): void
    {
        $payload = LicenseToken::verify(self::LICENSE, [base64_decode(self::PUBLIC_KEY)]);

        self::assertSame('LIC-CONTRACT-1', $payload['id']);
        self::assertSame('3f0c5d2e-8a41-4c7e-9b1a-2d5e6f7a8b9c', $payload['instance']);
        self::assertSame('Société Ivoirienne de Négoce', $payload['customer']);
        self::assertSame('2026-10-06', $payload['issuedAt']->format('Y-m-d'));
        self::assertSame(15, $payload['graceDays']);
        self::assertSame(['crm' => '2027-04-01', 'payroll' => '2027-10-06'], array_map(static fn (\DateTimeImmutable $d) => $d->format('Y-m-d'), $payload['modules']));
    }

    public function testUneLicenceDAcquisitionEmiseParLeMarketplaceSeRelit(): void
    {
        $dated = LicenseToken::verify(self::OWNERSHIP_DATED, [base64_decode(self::PUBLIC_KEY)]);
        self::assertSame([], $dated['modules']);
        self::assertSame('2027-06-30', $dated['ownership']['until']->format('Y-m-d'));
        self::assertSame('Hôtel Lagune', $dated['customer']);

        $perpetual = LicenseToken::verify(self::OWNERSHIP_PERPETUAL, [base64_decode(self::PUBLIC_KEY)]);
        self::assertSame(['until' => null], $perpetual['ownership']);
        self::assertSame(['payroll'], array_keys($perpetual['modules']));
    }

    public function testUneLicenceEnLigneAvecEssaiSeRelit(): void
    {
        $payload = LicenseToken::verify(self::TRIAL_RENEWABLE, [base64_decode(self::PUBLIC_KEY)]);
        self::assertSame(['hotel'], $payload['trials']);
        self::assertSame(['hotel' => '2026-11-05', 'payroll' => '2027-10-06'], array_map(static fn (\DateTimeImmutable $d) => $d->format('Y-m-d'), $payload['modules']));
        self::assertSame('2026-11-10', $payload['validUntil']?->format('Y-m-d'));
    }

    public function testUneArchiveSigneeParLeMarketplaceEstAcceptee(): void
    {
        self::assertTrue(PackageSignature::verify(PackageSignature::message('payroll', '1.2.0', self::PACKAGE_SHA256), self::PACKAGE_SIGNATURE, [base64_decode(self::PUBLIC_KEY)]));
        self::assertFalse(PackageSignature::verify(PackageSignature::message('payroll', '1.2.1', self::PACKAGE_SHA256), self::PACKAGE_SIGNATURE, [base64_decode(self::PUBLIC_KEY)]), 'Une autre version ne passe pas');
    }
}
