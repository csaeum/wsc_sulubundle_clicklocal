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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Sulu\Bundle\MediaBundle\Entity\Collection;
use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;

/**
 * Finds the media folder of a member: the one folder the user may add media to through an ACL entry of one of
 * their roles. A member may also view parent folders such as "Mitgliederdaten", but writes only in the own one.
 */
class MemberCollectionResolver
{
    /**
     * @param array<string, int> $permissions the bit values of Sulu's permission types (parameter sulu_security.permissions)
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly array $permissions,
    ) {
    }

    /**
     * Null when there is no such folder or more than one (admins and other users are never changed).
     */
    public function ownCollectionId(UserInterface $user): ?int
    {
        $roleIds = [];
        foreach ($user->getRoleObjects() as $role) {
            $roleIds[] = $role->getId();
        }
        if ([] === $roleIds) {
            return null;
        }

        $ids = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT entityIdInteger FROM se_access_controls'
            . ' WHERE entityClass = ? AND idRoles IN (?) AND (permissions & ?) > 0',
            [Collection::class, $roleIds, $this->permissions[PermissionTypes::ADD]],
            [ParameterType::STRING, ArrayParameterType::INTEGER, ParameterType::INTEGER],
        );

        return 1 === \count($ids) && null !== $ids[0] ? (int) $ids[0] : null;
    }

    /**
     * The folder a media item lives in, null if the media does not exist.
     */
    public function collectionOfMedia(int $mediaId): ?int
    {
        $id = $this->connection->fetchOne('SELECT idCollections FROM me_media WHERE id = ?', [$mediaId], [ParameterType::INTEGER]);

        return false === $id || null === $id ? null : (int) $id;
    }

    /**
     * The own folder and all its parents: the only folders a member may see in the folder list, so that they can
     * walk from the top down to their folder but never see or enter another member's folder.
     *
     * @return list<int>
     */
    public function visibleCollectionIds(int $ownCollectionId): array
    {
        $ids = $this->connection->fetchFirstColumn(
            'SELECT p.id FROM me_collections c JOIN me_collections p ON p.lft <= c.lft AND p.rgt >= c.rgt WHERE c.id = ?',
            [$ownCollectionId],
            [ParameterType::INTEGER],
        );

        return \array_map('intval', $ids);
    }
}
