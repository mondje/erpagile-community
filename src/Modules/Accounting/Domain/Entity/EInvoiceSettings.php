<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Entity;

use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Réglages de la certification électronique des factures d'une société (pays
 * dont le pack déclare `einvoice.php`) : adresse de la plateforme, clé API
 * (chiffrée, jamais renvoyée), point de vente et établissement déclarés,
 * certification automatique à la comptabilisation, dernier solde de stickers.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'acc_einvoice_settings')]
#[ORM\UniqueConstraint(name: 'uniq_acc_einvoice_company', columns: ['company_id'])]
class EInvoiceSettings
{
    use Identifiable;
    use TimestampableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'provider', type: Types::STRING, length: 20)]
    #[Groups(['summary', 'details'])]
    protected string $provider = '';

    #[ORM\Column(name: 'enabled', type: Types::BOOLEAN)]
    #[Groups(['summary', 'details'])]
    protected bool $enabled = false;

    #[ORM\Column(name: 'api_url', type: Types::STRING, length: 255, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Url(message: 'resource.field.invalid', requireTld: false)]
    #[Assert\Length(max: 255, maxMessage: 'resource.field.too_long')]
    protected ?string $apiUrl = null;

    /** Clé API chiffrée (App\Security\TwoFactor\SecretBox) ; écrite par `apiKey`, jamais lue. */
    #[ORM\Column(name: 'api_key', type: Types::STRING, length: 1000, nullable: true)]
    protected ?string $apiKeySealed = null;

    #[ORM\Column(name: 'point_of_sale', type: Types::STRING, length: 100, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long')]
    protected ?string $pointOfSale = null;

    #[ORM\Column(name: 'establishment', type: Types::STRING, length: 100, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long')]
    protected ?string $establishment = null;

    /** Modèle par défaut (B2C, B2B…) ; B2B dès que le client a un identifiant fiscal. */
    #[ORM\Column(name: 'default_template', type: Types::STRING, length: 10)]
    #[Groups(['summary', 'details'])]
    protected string $defaultTemplate = 'B2C';

    /** Code de taxe des lignes à TVA 0 % (exonération conventionnelle ou légale). */
    #[ORM\Column(name: 'exempt_code', type: Types::STRING, length: 10, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $exemptCode = null;

    #[ORM\Column(name: 'auto_certify', type: Types::BOOLEAN)]
    #[Groups(['summary', 'details'])]
    protected bool $autoCertify = true;

    #[ORM\Column(name: 'commercial_message', type: Types::STRING, length: 255, nullable: true)]
    #[Groups(['details'])]
    protected ?string $commercialMessage = null;

    #[ORM\Column(name: 'footer', type: Types::STRING, length: 255, nullable: true)]
    #[Groups(['details'])]
    protected ?string $footer = null;

    #[ORM\Column(name: 'sticker_balance', type: Types::INTEGER, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?int $stickerBalance = null;

    #[ORM\Column(name: 'last_warning', type: Types::STRING, length: 255, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $lastWarning = null;

    #[Groups(['summary', 'details'])]
    public function getLabel(): string
    {
        return strtoupper($this->provider);
    }

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function setProvider(string $provider): self
    {
        $this->provider = $provider;

        return $this;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): self
    {
        $this->enabled = $enabled;

        return $this;
    }

    public function getApiUrl(): ?string
    {
        return $this->apiUrl;
    }

    public function setApiUrl(?string $url): self
    {
        $this->apiUrl = '' === trim((string) $url) ? null : rtrim(trim((string) $url), '/');

        return $this;
    }

    public function getApiKeySealed(): ?string
    {
        return $this->apiKeySealed;
    }

    public function sealApiKey(?string $sealed): self
    {
        $this->apiKeySealed = $sealed;

        return $this;
    }

    /** La clé n'est jamais renvoyée : seulement si elle est renseignée. */
    #[Groups(['summary', 'details'])]
    #[SerializedName('hasApiKey')]
    public function hasApiKey(): bool
    {
        return null !== $this->apiKeySealed;
    }

    public function getPointOfSale(): ?string
    {
        return $this->pointOfSale;
    }

    public function setPointOfSale(?string $value): self
    {
        $this->pointOfSale = '' === trim((string) $value) ? null : trim((string) $value);

        return $this;
    }

    public function getEstablishment(): ?string
    {
        return $this->establishment;
    }

    public function setEstablishment(?string $value): self
    {
        $this->establishment = '' === trim((string) $value) ? null : trim((string) $value);

        return $this;
    }

    public function getDefaultTemplate(): string
    {
        return $this->defaultTemplate;
    }

    public function setDefaultTemplate(string $template): self
    {
        $this->defaultTemplate = strtoupper($template);

        return $this;
    }

    public function getExemptCode(): ?string
    {
        return $this->exemptCode;
    }

    public function setExemptCode(?string $code): self
    {
        $this->exemptCode = '' === trim((string) $code) ? null : strtoupper(trim((string) $code));

        return $this;
    }

    public function isAutoCertify(): bool
    {
        return $this->autoCertify;
    }

    public function setAutoCertify(bool $auto): self
    {
        $this->autoCertify = $auto;

        return $this;
    }

    public function getCommercialMessage(): ?string
    {
        return $this->commercialMessage;
    }

    public function setCommercialMessage(?string $message): self
    {
        $this->commercialMessage = '' === trim((string) $message) ? null : trim((string) $message);

        return $this;
    }

    public function getFooter(): ?string
    {
        return $this->footer;
    }

    public function setFooter(?string $footer): self
    {
        $this->footer = '' === trim((string) $footer) ? null : trim((string) $footer);

        return $this;
    }

    public function getStickerBalance(): ?int
    {
        return $this->stickerBalance;
    }

    public function getLastWarning(): ?string
    {
        return $this->lastWarning;
    }

    public function recordBalance(?int $balance, ?string $warning): self
    {
        $this->stickerBalance = $balance;
        $this->lastWarning = null === $warning || '' === trim($warning) ? null : mb_substr($warning, 0, 255);

        return $this;
    }
}
