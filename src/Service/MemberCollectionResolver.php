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

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Sulu\Component\Security\Authentication\UserInterface;

/**
 * Finds the media folder of a member and tells which folders belong to the member's own tree.
 *
 * The root folder has the key "mitglied-<id>" and the member's role the key "clicklocal_mitglied_<id>" (both set by
 * the provisioner). Below the root the member may create own subfolders. A member may also view the parent folders
 * such as "Mitgliederdaten", but writes only inside the own tree.
 */
class MemberCollectionResolver
{
    public const ROLE_KEY_PREFIX = 'clicklocal_mitglied_';

    public const FOLDER_KEY_PREFIX = 'mitglied-';

    /**
     * Suffix of the standard subfolder for slide images: "mitglied-<id>-slides".
     */
    public const SLIDES_KEY_SUFFIX = '-slides';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * The root folder of the member. Null for users without exactly one member role (admins and other users are
     * never changed) and when the folder does not exist.
     */
    public function ownCollectionId(UserInterface $user): ?int
    {
        $member = $this->memberRole($user);

        return null === $member ? null : $this->collectionIdByKey(self::FOLDER_KEY_PREFIX . $member[1]);
    }

    /**
     * The id of the role that belongs to the member, null for users without exactly one member role.
     */
    public function memberRoleId(UserInterface $user): ?int
    {
        $member = $this->memberRole($user);

        return null === $member ? null : $member[0];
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
     * The own folder and all its parents (to walk from the top down to the folder) plus everything below the own
     * folder: the only folders a member may see in the folder list.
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

        return \array_values(\array_unique([...\array_map('intval', $ids), ...$this->treeIds($ownCollectionId)]));
    }

    /**
     * The own folder and all folders below it.
     *
     * @return list<int>
     */
    public function treeIds(int $ownCollectionId): array
    {
        $ids = $this->connection->fetchFirstColumn(
            'SELECT c.id FROM me_collections c JOIN me_collections r ON c.lft >= r.lft AND c.rgt <= r.rgt WHERE r.id = ?',
            [$ownCollectionId],
            [ParameterType::INTEGER],
        );

        return \array_map('intval', $ids);
    }

    /**
     * Whether the folder is the own folder or lies below it.
     */
    public function isInOwnTree(int $collectionId, int $ownCollectionId): bool
    {
        return \in_array($collectionId, $this->treeIds($ownCollectionId), true);
    }

    /**
     * The root folder and the standard folder "Slides" are not renamed, moved or deleted by a member.
     */
    public function isProtectedFolder(int $collectionId, int $ownCollectionId): bool
    {
        if ($collectionId === $ownCollectionId) {
            return true;
        }

        $rootKey = $this->connection->fetchOne('SELECT collection_key FROM me_collections WHERE id = ?', [$ownCollectionId], [ParameterType::INTEGER]);
        $key = $this->connection->fetchOne('SELECT collection_key FROM me_collections WHERE id = ?', [$collectionId], [ParameterType::INTEGER]);

        return \is_string($rootKey) && '' !== $rootKey && $key === $rootKey . self::SLIDES_KEY_SUFFIX;
    }

    /**
     * @return array{0: int, 1: int}|null role id and member id
     */
    private function memberRole(UserInterface $user): ?array
    {
        $found = [];
        foreach ($user->getRoleObjects() as $role) {
            $key = (string) $role->getKey();
            $memberId = \substr($key, \strlen(self::ROLE_KEY_PREFIX));
            if (\str_starts_with($key, self::ROLE_KEY_PREFIX) && \ctype_digit($memberId)) {
                $found[] = [$role->getId(), (int) $memberId];
            }
        }

        return 1 === \count($found) ? $found[0] : null;
    }

    private function collectionIdByKey(string $key): ?int
    {
        $id = $this->connection->fetchOne('SELECT id FROM me_collections WHERE collection_key = ?', [$key]);

        return false === $id || null === $id ? null : (int) $id;
    }
}
