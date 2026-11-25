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

namespace WSC\SuluSchaufenster\Dto;

/**
 * What the provisioner created for a member.
 */
final readonly class ProvisioningResult
{
    public function __construct(
        public string $pageUuid,
        public int $collectionId,
        public int $roleId,
        public int $userId,
        public string $invitationLink,
        public bool $invitationSent,
    ) {
    }
}
