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

namespace WSC\SuluClickLocal\Tests\Service;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\SecurityBundle\Entity\Role;
use Sulu\Component\Security\Authentication\UserInterface;
use WSC\SuluClickLocal\Service\MemberCollectionResolver;
use WSC\SuluClickLocal\Service\SlideMediaReader;

/**
 * Runs against a small copy of Sulu's folder table (nested set), as the queries only need these columns.
 *
 * Tree: 1 Mitgliederdaten (1-12)
 *       ├ 2 mitglied-5 (2-7) ─ 3 mitglied-5-slides (3-4), 4 Fotos (5-6)
 *       └ 5 mitglied-6 (8-11) ─ 6 mitglied-6-slides (9-10)
 */
final class MemberCollectionResolverTest extends TestCase
{
    private Connection $connection;

    private MemberCollectionResolver $resolver;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->executeStatement('CREATE TABLE me_collections (id INTEGER PRIMARY KEY, collection_key VARCHAR(255) NULL, lft INTEGER, rgt INTEGER)');
        $this->connection->executeStatement('CREATE TABLE me_media (id INTEGER PRIMARY KEY, idCollections INTEGER)');
        foreach ([
            [1, 'mitgliederdaten', 1, 12],
            [2, 'mitglied-5', 2, 7],
            [3, 'mitglied-5-slides', 3, 4],
            [4, null, 5, 6],
            [5, 'mitglied-6', 8, 11],
            [6, 'mitglied-6-slides', 9, 10],
        ] as [$id, $key, $lft, $rgt]) {
            $this->connection->insert('me_collections', ['id' => $id, 'collection_key' => $key, 'lft' => $lft, 'rgt' => $rgt]);
        }
        $this->connection->insert('me_media', ['id' => 70, 'idCollections' => 4]);

        $this->resolver = new MemberCollectionResolver($this->connection);
    }

    public function testRootFolderIsFoundByTheRoleKey(): void
    {
        self::assertSame(2, $this->resolver->ownCollectionId($this->user(['clicklocal_mitglied_5'])));
        self::assertSame(5, $this->resolver->ownCollectionId($this->user(['clicklocal_mitglied_6'])));
    }

    public function testRootFolderIsStillFoundWhenSeveralFoldersHaveRights(): void
    {
        // Subfolders have their own rights entries: the number of folders with "add" must not matter
        self::assertSame(2, $this->resolver->ownCollectionId($this->user(['editor', 'clicklocal_mitglied_5'])));
    }

    public function testUsersWithoutExactlyOneMemberRoleHaveNoOwnFolder(): void
    {
        self::assertNull($this->resolver->ownCollectionId($this->user(['administrator'])));
        self::assertNull($this->resolver->ownCollectionId($this->user(['clicklocal_mitglied_5', 'clicklocal_mitglied_6'])));
        self::assertNull($this->resolver->ownCollectionId($this->user(['clicklocal_mitglied_9'])));
        self::assertNull($this->resolver->ownCollectionId($this->user(['clicklocal_mitglied_x'])));
    }

    public function testRoleIdOfTheMember(): void
    {
        self::assertSame(1, $this->resolver->memberRoleId($this->user(['clicklocal_mitglied_5'])));
        self::assertNull($this->resolver->memberRoleId($this->user(['administrator'])));
    }

    public function testTreeContainsTheFolderAndItsSubfolders(): void
    {
        self::assertEqualsCanonicalizing([2, 3, 4], $this->resolver->treeIds(2));
        self::assertTrue($this->resolver->isInOwnTree(4, 2));
        self::assertTrue($this->resolver->isInOwnTree(2, 2));
        self::assertFalse($this->resolver->isInOwnTree(6, 2));
        self::assertFalse($this->resolver->isInOwnTree(1, 2));
    }

    public function testVisibleFoldersArePathAndOwnTreeButNoOtherMember(): void
    {
        self::assertEqualsCanonicalizing([1, 2, 3, 4], $this->resolver->visibleCollectionIds(2));
    }

    public function testRootAndSlidesFolderAreProtected(): void
    {
        self::assertTrue($this->resolver->isProtectedFolder(2, 2));
        self::assertTrue($this->resolver->isProtectedFolder(3, 2));
        self::assertFalse($this->resolver->isProtectedFolder(4, 2));
        // The slides folder of another member is not protected by the own root, it is outside of the tree anyway
        self::assertFalse($this->resolver->isProtectedFolder(6, 2));
    }

    public function testMediaInASubfolderBelongsToTheTree(): void
    {
        $reader = new SlideMediaReader($this->connection);

        self::assertTrue($reader->isInTree(4, 2));
        self::assertTrue($reader->isInTree(2, 2));
        self::assertFalse($reader->isInTree(6, 2));
        self::assertSame(4, $this->resolver->collectionOfMedia(70));
    }

    /**
     * @param list<string> $keys
     */
    private function user(array $keys): UserInterface
    {
        $roles = [];
        foreach ($keys as $index => $key) {
            $role = $this->createStub(Role::class);
            $role->method('getKey')->willReturn($key);
            $role->method('getId')->willReturn($index + 1);
            $roles[] = $role;
        }
        $user = $this->createStub(UserInterface::class);
        $user->method('getRoleObjects')->willReturn($roles);

        return $user;
    }
}
