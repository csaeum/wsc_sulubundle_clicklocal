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
 * A screen that shows the slides (in a shop window, in the town hall). The identifier is the sub domain the
 * screen calls, for example "rathaus" for rathaus.example.org.
 */
class Monitor
{
    public const RESOURCE_KEY = 'wsc_clicklocal_monitore';

    public const DEFAULT_INTERVAL = 5;

    /** The smallest side of an image is allowed to be this share of the screen's side (in percent) */
    public const MINIMUM_PERCENT = 50;

    // Set by Doctrine through reflection, never in code
    // @phpstan-ignore property.unusedType
    private ?int $id = null;

    private string $name = '';

    private string $identifier = '';

    private int $intervalSeconds = self::DEFAULT_INTERVAL;

    private Ausrichtung $orientation = Ausrichtung::Quer;

    private int $width = 1920;

    private int $height = 1080;

    private ?int $maxSlidesPerMember = null;

    private bool $active = true;

    private LogoPosition $logoPosition = LogoPosition::DEFAULT;

    private ?\DateTimeImmutable $lastSeenAt = null;

    private ?\DateTimeImmutable $outageNotifiedAt = null;

    private \DateTimeImmutable $createdAt;

    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getIdentifier(): string
    {
        return $this->identifier;
    }

    public function getIntervalSeconds(): int
    {
        return $this->intervalSeconds;
    }

    public function getOrientation(): Ausrichtung
    {
        return $this->orientation;
    }

    public function getWidth(): int
    {
        return $this->width;
    }

    public function getHeight(): int
    {
        return $this->height;
    }

    /**
     * Quota Y of this monitor: slides per member at the same time. Null = the member's or the general value applies.
     */
    public function getMaxSlidesPerMember(): ?int
    {
        return $this->maxSlidesPerMember;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * Where the logo of the installation stands on the screen of this monitor.
     */
    public function getLogoPosition(): LogoPosition
    {
        return $this->logoPosition;
    }

    public function getLastSeenAt(): ?\DateTimeImmutable
    {
        return $this->lastSeenAt;
    }

    /**
     * When the admins were told that this monitor is offline. Null = not told (or the monitor is back).
     */
    public function getOutageNotifiedAt(): ?\DateTimeImmutable
    {
        return $this->outageNotifiedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function apply(string $name, string $identifier, int $intervalSeconds, Ausrichtung $orientation, int $width, int $height, ?int $maxSlidesPerMember, bool $active): static
    {
        $this->name = $name;
        $this->identifier = $identifier;
        $this->intervalSeconds = $intervalSeconds;
        $this->orientation = $orientation;
        $this->width = $width;
        $this->height = $height;
        $this->maxSlidesPerMember = $maxSlidesPerMember;
        $this->active = $active;
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }

    public function applyLogoPosition(LogoPosition $position): static
    {
        $this->logoPosition = $position;
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }

    public function seen(\DateTimeImmutable $at): static
    {
        $this->lastSeenAt = $at;
        // A monitor that asks for its page is back: the next outage is announced again
        $this->outageNotifiedAt = null;

        return $this;
    }

    public function markOutageNotified(\DateTimeImmutable $at): static
    {
        $this->outageNotifiedAt = $at;

        return $this;
    }

    /**
     * The picture size a slide should have to fill the screen.
     *
     * @return array{width: int, height: int}
     */
    public function recommendedSize(): array
    {
        return ['width' => $this->width, 'height' => $this->height];
    }

    /**
     * The smallest picture that still looks fine on this screen.
     *
     * @return array{width: int, height: int}
     */
    public function minimumSize(): array
    {
        return [
            'width' => (int) \ceil($this->width * self::MINIMUM_PERCENT / 100),
            'height' => (int) \ceil($this->height * self::MINIMUM_PERCENT / 100),
        ];
    }
}
