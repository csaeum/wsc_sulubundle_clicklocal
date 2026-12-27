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
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\SecurityBundle\Entity\Permission;
use Sulu\Bundle\SecurityBundle\Entity\Role;
use Symfony\Component\Console\Tester\CommandTester;
use WSC\SuluClickLocal\Admin\EinstellungenAdmin;
use WSC\SuluClickLocal\Command\RollenMailTexteErgaenzenCommand;

final class RollenMailTexteErgaenzenCommandTest extends TestCase
{
    public function testDryRunChangesNothing(): void
    {
        $role = $this->role([EinstellungenAdmin::SECURITY_CONTEXT => 80]);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($this->repository([$role]));
        $entityManager->expects($this->never())->method('flush');

        $tester = new CommandTester(new RollenMailTexteErgaenzenCommand($entityManager));
        $tester->execute([]);

        $this->assertStringContainsString('1 Rolle(n) würden', $tester->getDisplay());
        $this->assertCount(1, $role->getPermissions());
    }

    public function testApplyCopiesThePermissionsOfTheSettingsRight(): void
    {
        $admin = $this->role([EinstellungenAdmin::SECURITY_CONTEXT => 80]);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($this->repository([$admin]));
        $entityManager->expects($this->once())->method('flush');

        $tester = new CommandTester(new RollenMailTexteErgaenzenCommand($entityManager));
        $tester->execute(['--apply' => true]);

        $this->assertSame(80, $this->bits($admin, EinstellungenAdmin::MAIL_SECURITY_CONTEXT));
    }

    public function testMemberRolesAndRolesWithTheRightAreLeftAlone(): void
    {
        $member = $this->role(['sulu.settings.tags' => 64]);
        $done = $this->role([EinstellungenAdmin::SECURITY_CONTEXT => 80, EinstellungenAdmin::MAIL_SECURITY_CONTEXT => 64]);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($this->repository([$member, $done]));

        $tester = new CommandTester(new RollenMailTexteErgaenzenCommand($entityManager));
        $tester->execute(['--apply' => true]);

        $this->assertStringContainsString('0 Rolle(n) haben', $tester->getDisplay());
        $this->assertCount(1, $member->getPermissions());
        $this->assertSame(64, $this->bits($done, EinstellungenAdmin::MAIL_SECURITY_CONTEXT));
    }

    /**
     * @param array<string, int> $rights context => permission bits
     */
    private function role(array $rights): Role
    {
        $role = new Role();
        foreach ($rights as $context => $bits) {
            $permission = new Permission();
            $permission->setContext($context);
            $permission->setPermissions($bits);
            $permission->setRole($role);
            $role->addPermission($permission);
        }

        return $role;
    }

    private function bits(Role $role, string $context): ?int
    {
        foreach ($role->getPermissions() as $permission) {
            if ($context === $permission->getContext()) {
                return $permission->getPermissions();
            }
        }

        return null;
    }

    /**
     * @param list<Role> $roles
     *
     * @return EntityRepository<Role>
     */
    private function repository(array $roles): EntityRepository
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findAll')->willReturn($roles);

        return $repository;
    }
}
