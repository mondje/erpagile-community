<?php

declare(strict_types=1);

namespace App\Modules\Accounting\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Core\Localization\Localization;
use App\Modules\Accounting\Domain\Entity\EInvoiceSettings;
use App\Security\TwoFactor\SecretBox;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Réglages de la certification électronique des factures (une ligne par
 * société dont le pays la prévoit, créée par l'Installer). La clé API s'écrit
 * par `apiKey` (chiffrée aussitôt) et n'est jamais renvoyée : `hasApiKey`
 * dit seulement qu'elle est renseignée ; une clé vide garde l'ancienne.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/accounting/einvoice-settings', name: 'accounting_einvoice_settings_')]
class EInvoiceSettingsController extends ResourceController
{
    public function __construct(private readonly SecretBox $box)
    {
    }

    protected static function entityClass(): string
    {
        return EInvoiceSettings::class;
    }

    protected static function moduleCode(): string
    {
        return 'accounting';
    }

    protected static function permissionResource(): string
    {
        return 'einvoice_settings';
    }

    protected static function readOnlyFields(): array
    {
        return ['provider', 'stickerBalance', 'lastWarning', 'apiKeySealed'];
    }

    protected function prepare(object $entity, array $data, EntityManagerInterface $em, bool $creating): void
    {
        /** @var EInvoiceSettings $entity */
        $key = trim((string) ($data['apiKey'] ?? ''));
        if ('' !== $key) {
            $entity->sealApiKey($this->box->seal($key));
        }
        if ('' === $entity->getProvider()) {
            $entity->setProvider((string) (Localization::einvoice($entity->getCompany())['provider'] ?? ''));
        }
    }

    protected function check(object $entity, EntityManagerInterface $em, bool $creating): array
    {
        /** @var EInvoiceSettings $entity */
        $pack = Localization::einvoice($entity->getCompany()) ?? [];
        if (!in_array($entity->getDefaultTemplate(), (array) ($pack['templates'] ?? ['B2C']), true)) {
            return ['defaultTemplate' => ['resource.field.invalid']];
        }
        if (null !== $entity->getExemptCode() && !in_array($entity->getExemptCode(), (array) ($pack['exemptCodes'] ?? []), true)) {
            return ['exemptCode' => ['resource.field.invalid']];
        }
        if ($entity->isEnabled() && (null === $entity->getApiUrl() || !$entity->hasApiKey() || null === $entity->getPointOfSale() || null === $entity->getEstablishment())) {
            return ['enabled' => ['accounting.einvoice.enable_incomplete']];
        }

        return [];
    }
}
