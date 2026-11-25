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

namespace WSC\SuluSchaufenster\Service;

use Sulu\Component\Security\Authorization\AccessControl\AccessControlManagerInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Page\Domain\Model\Page;
use WSC\SuluSchaufenster\Entity\Mitglied;

/**
 * The rights of a member's role on the own page: view and edit, and "live" (publish) only when the member
 * needs no review. Without "live" Sulu hides the publish button and the member can only save drafts.
 */
class MemberPageAccess
{
    /**
     * @param array<string, int> $permissions the bit values of Sulu's permission types
     */
    public function __construct(
        private readonly AccessControlManagerInterface $accessControlManager,
        private readonly array $permissions,
    ) {
    }

    public function apply(Mitglied $mitglied): void
    {
        $uuid = $mitglied->getPageUuid();
        $roleId = $mitglied->getRoleId();
        if (null === $uuid || null === $roleId) {
            return;
        }

        $allowed = [PermissionTypes::VIEW, PermissionTypes::EDIT];
        if (!$mitglied->isReviewRequired()) {
            $allowed[] = PermissionTypes::LIVE;
        }

        $grants = [];
        foreach (\array_keys($this->permissions) as $type) {
            $grants[$type] = \in_array($type, $allowed, true);
        }

        $existing = $this->accessControlManager->getPermissions(Page::class, $uuid);
        $existing[$roleId] = $grants;
        $this->accessControlManager->setPermissions(Page::class, $uuid, $existing);
    }
}
