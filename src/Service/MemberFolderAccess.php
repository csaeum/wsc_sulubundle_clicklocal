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

namespace WSC\SuluClickLocal\Service;

use Sulu\Bundle\MediaBundle\Entity\Collection;
use Sulu\Component\Security\Authorization\AccessControl\AccessControlManagerInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;

/**
 * Gives the role of a member the rights on a folder of the own tree. Sulu does not pass rights on to subfolders and
 * gives new folders no entry, so every folder of a member needs its own entry.
 */
class MemberFolderAccess
{
    /**
     * @param array<string, int> $permissions the bit values of Sulu's permission types (parameter sulu_security.permissions)
     */
    public function __construct(
        private readonly AccessControlManagerInterface $accessControlManager,
        private readonly array $permissions,
    ) {
    }

    /**
     * View, add, edit and delete on the folder, and nothing for any other role.
     *
     * The existing permissions are deliberately not read: for a folder without entries of its own Sulu reports those
     * of the parent folder ("Mitgliederdaten"), where every member's role may view. Taking them over would let all
     * members see this folder.
     */
    public function grant(int $collectionId, int $roleId): void
    {
        $grants = [];
        foreach (\array_keys($this->permissions) as $type) {
            $grants[$type] = \in_array($type, [PermissionTypes::VIEW, PermissionTypes::ADD, PermissionTypes::EDIT, PermissionTypes::DELETE], true);
        }

        $this->accessControlManager->setPermissions(Collection::class, (string) $collectionId, [$roleId => $grants]);
    }
}
