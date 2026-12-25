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

namespace WSC\SuluClickLocal\Tests\Command;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\MockObject\Rule\InvocationOrder;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ContactBundle\Entity\AccountInterface;
use Sulu\Bundle\SecurityBundle\Entity\Permission;
use Sulu\Bundle\SecurityBundle\Entity\Role;
use Symfony\Component\Console\Tester\CommandTester;
use WSC\SuluClickLocal\Admin\MeineMedienAdmin;
use WSC\SuluClickLocal\Command\RollenMedienErgaenzenCommand;
use WSC\SuluClickLocal\Entity\Mitglied;

final class RollenMedienErgaenzenCommandTest extends TestCase
{
    private const BITS = ['view' => 64, 'add' => 32, 'edit' => 16, 'delete' => 8, 'archive' => 4, 'live' => 2, 'security' => 1];

    public function testDryRunChangesNothing(): void
    {
        $role = new Role();
        $entityManager = $this->entityManager([$this->member(5)], [5 => $role], $this->never());

        $tester = new CommandTester(new RollenMedienErgaenzenCommand($entityManager, self::BITS));
        $tester->execute([]);

        $this->assertStringContainsString('1 Rolle(n) würden', $tester->getDisplay());
        $this->assertCount(0, $role->getPermissions());
    }

    public function testApplyAddsOnlyTheMissingRightsWithTheRightBits(): void
    {
        $role = new Role();
        $existing = new Permission();
        $existing->setContext('sulu.settings.tags');
        $existing->setPermissions(self::BITS['view']);
        $existing->setRole($role);
        $role->addPermission($existing);

        $entityManager = $this->entityManager([$this->member(5)], [5 => $role], $this->once());

        $tester = new CommandTester(new RollenMedienErgaenzenCommand($entityManager, self::BITS));
        $tester->execute(['--apply' => true]);

        $contexts = [];
        foreach ($role->getPermissions() as $permission) {
            $contexts[$permission->getContext()] = $permission->getPermissions();
        }
        // The tag right was there already and stays untouched, only the own right is new
        $this->assertSame(
            [
                'sulu.settings.tags' => self::BITS['view'],
                MeineMedienAdmin::SECURITY_CONTEXT => self::BITS['view'] + self::BITS['add'] + self::BITS['edit'] + self::BITS['delete'],
            ],
            $contexts,
        );
    }

    public function testRoleWithAllRightsIsLeftAlone(): void
    {
        $role = new Role();
        foreach (MeineMedienAdmin::MEMBER_RIGHTS as $context => $types) {
            $permission = new Permission();
            $permission->setContext($context);
            $permission->setPermissions(1);
            $permission->setRole($role);
            $role->addPermission($permission);
        }

        $entityManager = $this->entityManager([$this->member(5)], [5 => $role]);
        $tester = new CommandTester(new RollenMedienErgaenzenCommand($entityManager, self::BITS));
        $tester->execute(['--apply' => true]);

        $this->assertStringContainsString('0 Rolle(n) haben', $tester->getDisplay());
        $this->assertCount(2, $role->getPermissions());
    }

    public function testMemberWithoutRoleIsSkipped(): void
    {
        $entityManager = $this->entityManager([$this->member(null)], []);
        $tester = new CommandTester(new RollenMedienErgaenzenCommand($entityManager, self::BITS));
        $tester->execute(['--apply' => true]);

        $this->assertStringContainsString('0 Rolle(n) haben', $tester->getDisplay());
    }

    private function member(?int $roleId): Mitglied
    {
        $member = new Mitglied($this->createStub(AccountInterface::class));
        $member->setRoleId($roleId);

        return $member;
    }

    /**
     * @param list<Mitglied>   $members
     * @param array<int, Role> $roles
     * @param ?InvocationOrder $flushCalls how often the changes must be flushed, null = not checked
     */
    private function entityManager(array $members, array $roles, ?InvocationOrder $flushCalls = null): EntityManagerInterface
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findAll')->willReturn($members);
        if (null === $flushCalls) {
            $entityManager = $this->createStub(EntityManagerInterface::class);
        } else {
            $entityManager = $this->createMock(EntityManagerInterface::class);
            $entityManager->expects($flushCalls)->method('flush');
        }
        $entityManager->method('getRepository')->willReturn($repository);
        $entityManager->method('find')->willReturnCallback(static fn (string $class, mixed $id): ?Role => $roles[$id] ?? null);

        return $entityManager;
    }
}
