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

/**
 * One picture that runs on the monitors. A slide of a member counts for the quotas X and Y; a slide of the
 * community (member is null) needs no approval and has no quota. The picture is a file in the Sulu media library
 * (the folder "mitglied-<id>" of the member), only its id is kept here.
 */
class Slide
{
    public const RESOURCE_KEY = 'wsc_schaufenster_slides';

    // Set by Doctrine through reflection, never in code
    // @phpstan-ignore property.unusedType
    private ?int $id = null;

    private string $title = '';

    private SlideStatus $status = SlideStatus::Entwurf;

    private ?string $rejectionReason = null;

    private ?int $reviewedBy = null;

    private ?\DateTimeImmutable $reviewedAt = null;

    private bool $active = true;

    private ?\DateTimeImmutable $validFrom = null;

    private ?\DateTimeImmutable $validTo = null;

    private ?\DateTimeImmutable $expiredNotifiedAt = null;

    private bool $rightsConfirmed = false;

    private bool $peopleShown = false;

    private bool $peopleConsent = false;

    private ?\DateTimeImmutable $termsConfirmedAt = null;

    private \DateTimeImmutable $createdAt;

    private \DateTimeImmutable $updatedAt;

    /**
     * @param Mitglied|null $mitglied the owner, null for a slide of the community
     * @param int           $mediaId  the picture in the Sulu media library
     */
    public function __construct(private ?Mitglied $mitglied, private int $mediaId)
    {
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMitglied(): ?Mitglied
    {
        return $this->mitglied;
    }

    public function isCommunity(): bool
    {
        return null === $this->mitglied;
    }

    public function getMediaId(): int
    {
        return $this->mediaId;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getStatus(): SlideStatus
    {
        return $this->status;
    }

    public function getRejectionReason(): ?string
    {
        return $this->rejectionReason;
    }

    public function getReviewedBy(): ?int
    {
        return $this->reviewedBy;
    }

    public function getReviewedAt(): ?\DateTimeImmutable
    {
        return $this->reviewedAt;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function getValidFrom(): ?\DateTimeImmutable
    {
        return $this->validFrom;
    }

    public function getValidTo(): ?\DateTimeImmutable
    {
        return $this->validTo;
    }

    public function getExpiredNotifiedAt(): ?\DateTimeImmutable
    {
        return $this->expiredNotifiedAt;
    }

    public function markExpiredNotified(\DateTimeImmutable $at): static
    {
        $this->expiredNotifiedAt = $at;

        return $this;
    }

    public function isExpired(\DateTimeImmutable $now): bool
    {
        return null !== $this->validTo && $now > $this->validTo;
    }

    public function isPlanned(\DateTimeImmutable $now): bool
    {
        return null !== $this->validFrom && $now < $this->validFrom;
    }

    public function isRightsConfirmed(): bool
    {
        return $this->rightsConfirmed;
    }

    public function isPeopleShown(): bool
    {
        return $this->peopleShown;
    }

    public function isPeopleConsent(): bool
    {
        return $this->peopleConsent;
    }

    /**
     * When the owner last confirmed the rights (and the consent of the people shown). Null for slides of the community.
     */
    public function getTermsConfirmedAt(): ?\DateTimeImmutable
    {
        return $this->termsConfirmedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Content the owner or an admin edits. A member's slide that was approved before is not approved any more
     * when the picture or a text changes and the member needs a review: the caller decides with $review.
     *
     * @throws \InvalidArgumentException when the slide has to confirm rights or consent and did not
     */
    public function apply(string $title, int $mediaId, bool $active, ?\DateTimeImmutable $validFrom, ?\DateTimeImmutable $validTo, bool $rightsConfirmed, bool $peopleShown, bool $peopleConsent, bool $review = false): static
    {
        if (null !== $validFrom && null !== $validTo && $validTo < $validFrom) {
            throw new \InvalidArgumentException('„Gültig bis“ liegt vor „Gültig von“.');
        }
        if (!$this->isCommunity()) {
            if (!$rightsConfirmed) {
                throw new \InvalidArgumentException('Bitte bestätigen Sie, dass Sie die Rechte am Bild haben.');
            }
            if ($peopleShown && !$peopleConsent) {
                throw new \InvalidArgumentException('Bitte bestätigen Sie die Einwilligung der abgebildeten Personen.');
            }
        }

        $contentChanged = $title !== $this->title || $mediaId !== $this->mediaId;
        $this->title = $title;
        $this->mediaId = $mediaId;
        $this->active = $active;
        $this->validFrom = $validFrom;
        if ($validTo != $this->validTo) {
            // A new end date is a new chance for the notice that the slide has expired
            $this->expiredNotifiedAt = null;
        }
        $this->validTo = $validTo;
        $this->rightsConfirmed = $rightsConfirmed;
        $this->peopleShown = $peopleShown;
        $this->peopleConsent = $peopleShown && $peopleConsent;
        $this->updatedAt = new \DateTimeImmutable();
        if (!$this->isCommunity()) {
            $this->termsConfirmedAt = $this->updatedAt;
        }

        if ($review && $contentChanged && SlideStatus::Freigegeben === $this->status) {
            $this->status = SlideStatus::ZurPruefung;
        }

        return $this;
    }

    /**
     * The member hands the slide in. Without a review requirement it is approved at once by the caller.
     */
    public function submit(): static
    {
        if (SlideStatus::Entwurf !== $this->status && SlideStatus::Abgelehnt !== $this->status) {
            throw new \LogicException('Nur ein Entwurf oder eine abgelehnte Slide kann zur Prüfung gegeben werden.');
        }
        $this->status = SlideStatus::ZurPruefung;
        $this->rejectionReason = null;
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }

    /**
     * @param int|null $userId the admin who approved, null when the approval is automatic
     */
    public function approve(?int $userId, \DateTimeImmutable $at): static
    {
        $this->status = SlideStatus::Freigegeben;
        $this->rejectionReason = null;
        $this->reviewedBy = $userId;
        $this->reviewedAt = $at;
        $this->updatedAt = $at;

        return $this;
    }

    /**
     * Rejects a slide or blocks one that already runs. The reason is shown to the member.
     */
    public function reject(string $reason, int $userId, \DateTimeImmutable $at): static
    {
        if ('' === \trim($reason)) {
            throw new \InvalidArgumentException('Bitte einen Grund angeben.');
        }
        $this->status = SlideStatus::Abgelehnt;
        $this->rejectionReason = \trim($reason);
        $this->reviewedBy = $userId;
        $this->reviewedAt = $at;
        $this->updatedAt = $at;

        return $this;
    }

    /**
     * Whether the slide may run on a monitor at this moment (the monitors are checked separately).
     * A paused member's slides are taken out by the caller, because the pause is the member's.
     */
    public function isRunning(\DateTimeImmutable $now): bool
    {
        if (SlideStatus::Freigegeben !== $this->status || !$this->active) {
            return false;
        }
        if (null !== $this->validFrom && $now < $this->validFrom) {
            return false;
        }

        return null === $this->validTo || $now <= $this->validTo;
    }
}
