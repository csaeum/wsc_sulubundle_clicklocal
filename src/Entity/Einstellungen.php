<?php

declare(strict_types=1);

/*
 * This file is part of WSC Sulu ClickLocal Bundle.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

namespace WSC\SuluClickLocal\Entity;

/**
 * The general settings of the installation: one row (id 1). A null value means "not set here", then the fixed
 * default applies. A member's own quota beats these values, see GeneralSettings.
 */
class Einstellungen
{
    public const ID = 1;

    private int $id = self::ID;

    private ?int $maxSlides = null;

    private ?int $maxSlidesPerMonitor = null;

    private ?int $entryRetentionDays = null;

    private ?int $formMinSeconds = null;

    private bool $slideReviewRequired = false;

    /**
     * @var array<string, array{subject?: string, text?: string}>|null
     */
    private ?array $mailTexts = null;

    private ?string $mailName = null;

    private ?int $mailLogoId = null;

    private ?string $mailColor = null;

    private ?string $mailWebsite = null;

    private ?int $siteLogoId = null;

    private ?string $utmSource = null;

    private ?string $utmMedium = null;

    private ?string $utmCampaign = null;

    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getMaxSlides(): ?int
    {
        return $this->maxSlides;
    }

    public function getMaxSlidesPerMonitor(): ?int
    {
        return $this->maxSlidesPerMonitor;
    }

    public function getEntryRetentionDays(): ?int
    {
        return $this->entryRetentionDays;
    }

    public function getFormMinSeconds(): ?int
    {
        return $this->formMinSeconds;
    }

    /**
     * Every slide of every member is checked by an admin before it runs (a member's own flag adds to this).
     */
    public function isSlideReviewRequired(): bool
    {
        return $this->slideReviewRequired;
    }

    /**
     * @return array<string, array{subject?: string, text?: string}> the texts the admin changed, by key of MailTexts::CATALOG
     */
    public function getMailTexts(): array
    {
        return $this->mailTexts ?? [];
    }

    public function getMailName(): ?string
    {
        return $this->mailName;
    }

    public function getMailLogoId(): ?int
    {
        return $this->mailLogoId;
    }

    public function getMailColor(): ?string
    {
        return $this->mailColor;
    }

    public function getMailWebsite(): ?string
    {
        return $this->mailWebsite;
    }

    /**
     * The logo of the installation shown on the monitors (id of a picture of the media library).
     */
    public function getSiteLogoId(): ?int
    {
        return $this->siteLogoId;
    }

    public function getUtmSource(): ?string
    {
        return $this->utmSource;
    }

    public function getUtmMedium(): ?string
    {
        return $this->utmMedium;
    }

    public function getUtmCampaign(): ?string
    {
        return $this->utmCampaign;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function apply(?int $maxSlides, ?int $maxSlidesPerMonitor, ?int $entryRetentionDays, ?int $formMinSeconds, bool $slideReviewRequired = false): static
    {
        $this->maxSlides = $maxSlides;
        $this->maxSlidesPerMonitor = $maxSlidesPerMonitor;
        $this->entryRetentionDays = $entryRetentionDays;
        $this->formMinSeconds = $formMinSeconds;
        $this->slideReviewRequired = $slideReviewRequired;
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }

    /**
     * @param array<string, array{subject?: string, text?: string}> $texts
     */
    public function applyMail(array $texts, ?string $name, ?int $logoId, ?string $color, ?string $website): static
    {
        $this->mailTexts = [] === $texts ? null : $texts;
        $this->mailName = $name;
        $this->mailLogoId = $logoId;
        $this->mailColor = $color;
        $this->mailWebsite = $website;
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }

    public function applySiteLogo(?int $logoId): static
    {
        $this->siteLogoId = $logoId;
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }

    /**
     * Values of the utm parameters on the outgoing links of the member pages (issue #138). An empty value means the default.
     */
    public function applyUtm(?string $source, ?string $medium, ?string $campaign): static
    {
        $this->utmSource = $source;
        $this->utmMedium = $medium;
        $this->utmCampaign = $campaign;
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }
}
