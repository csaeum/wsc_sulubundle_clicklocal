<?php

declare(strict_types=1);

/*
 * This file is part of WSC Sulu Schaufenster Bundle.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

namespace WSC\SuluSchaufenster\Entity;

use Sulu\Bundle\ContactBundle\Entity\AccountInterface;

/**
 * A member of the community: one Sulu organisation (account) plus status, quotas and review flag.
 * Page, role, form and users are linked by the provisioner (later issues), users via the account's contacts.
 */
class Mitglied
{
    public const RESOURCE_KEY = 'wsc_schaufenster_mitglieder';

    public const DEFAULT_MAX_SLIDES = 100;

    public const DEFAULT_MAX_SLIDES_PER_MONITOR = 5;

    // Set by Doctrine through reflection, never in code
    // @phpstan-ignore property.unusedType
    private ?int $id = null;

    private ?string $pageUuid = null;

    private ?int $formId = null;

    private ?int $roleId = null;

    private MitgliedStatus $status = MitgliedStatus::Aktiv;

    private ?int $maxSlides = null;

    private ?int $maxSlidesPerMonitor = null;

    private bool $reviewRequired = false;

    private ?bool $visibleBeforePause = null;

    private \DateTimeImmutable $createdAt;

    private \DateTimeImmutable $updatedAt;

    public function __construct(private AccountInterface $account)
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAccount(): AccountInterface
    {
        return $this->account;
    }

    public function getPageUuid(): ?string
    {
        return $this->pageUuid;
    }

    public function setPageUuid(?string $pageUuid): static
    {
        $this->pageUuid = $pageUuid;

        return $this;
    }

    public function getFormId(): ?int
    {
        return $this->formId;
    }

    public function setFormId(?int $formId): static
    {
        $this->formId = $formId;

        return $this;
    }

    public function getRoleId(): ?int
    {
        return $this->roleId;
    }

    public function setRoleId(?int $roleId): static
    {
        $this->roleId = $roleId;

        return $this;
    }

    public function getStatus(): MitgliedStatus
    {
        return $this->status;
    }

    public function setStatus(MitgliedStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function isActive(): bool
    {
        return MitgliedStatus::Aktiv === $this->status;
    }

    public function getMaxSlides(): ?int
    {
        return $this->maxSlides;
    }

    public function setMaxSlides(?int $maxSlides): static
    {
        $this->maxSlides = $maxSlides;

        return $this;
    }

    /**
     * Quota X: own value or the default when none is set.
     */
    public function getEffectiveMaxSlides(): int
    {
        return $this->maxSlides ?? self::DEFAULT_MAX_SLIDES;
    }

    public function getMaxSlidesPerMonitor(): ?int
    {
        return $this->maxSlidesPerMonitor;
    }

    public function setMaxSlidesPerMonitor(?int $maxSlidesPerMonitor): static
    {
        $this->maxSlidesPerMonitor = $maxSlidesPerMonitor;

        return $this;
    }

    /**
     * Quota Y: own value or the default when none is set (a monitor may override it again).
     */
    public function getEffectiveMaxSlidesPerMonitor(): int
    {
        return $this->maxSlidesPerMonitor ?? self::DEFAULT_MAX_SLIDES_PER_MONITOR;
    }

    public function isReviewRequired(): bool
    {
        return $this->reviewRequired;
    }

    public function setReviewRequired(bool $reviewRequired): static
    {
        $this->reviewRequired = $reviewRequired;

        return $this;
    }

    public function getVisibleBeforePause(): ?bool
    {
        return $this->visibleBeforePause;
    }

    public function setVisibleBeforePause(?bool $visibleBeforePause): static
    {
        $this->visibleBeforePause = $visibleBeforePause;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
