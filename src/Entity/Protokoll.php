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
 * One line of the log of approvals, rejections and blocks (issue #43): which object, what was decided, by whom,
 * when and why. The object is stored as type, id and a copy of the title, so the line stays readable after the
 * slide is deleted. A line belongs to a member and is removed with the member (privacy).
 */
class Protokoll
{
    public const TYPE_SLIDE = 'slide';

    public const TYPE_PAGE = 'seite';

    // Set by Doctrine through reflection, never in code
    // @phpstan-ignore property.unusedType
    private ?int $id = null;

    private \DateTimeImmutable $createdAt;

    public function __construct(
        private ?Mitglied $mitglied,
        private string $objectType,
        private int $objectId,
        private string $objectTitle,
        private ProtokollAktion $action,
        private ?int $userId,
        private string $userName,
        private ?string $reason,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMitglied(): ?Mitglied
    {
        return $this->mitglied;
    }

    public function getObjectType(): string
    {
        return $this->objectType;
    }

    public function getObjectId(): int
    {
        return $this->objectId;
    }

    public function getObjectTitle(): string
    {
        return $this->objectTitle;
    }

    public function getAction(): ProtokollAktion
    {
        return $this->action;
    }

    public function getUserId(): ?int
    {
        return $this->userId;
    }

    public function getUserName(): string
    {
        return $this->userName;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
