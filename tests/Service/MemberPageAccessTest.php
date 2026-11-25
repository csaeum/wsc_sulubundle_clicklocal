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

namespace WSC\SuluSchaufenster\Tests\Service;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ContactBundle\Entity\Account;
use Sulu\Component\Security\Authorization\AccessControl\AccessControlManagerInterface;
use Sulu\Page\Domain\Model\Page;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Service\MemberPageAccess;

final class MemberPageAccessTest extends TestCase
{
    private const PERMISSIONS = ['view' => 64, 'add' => 32, 'edit' => 16, 'delete' => 8, 'security' => 4, 'live' => 2];

    public function testMemberWithoutReviewMayPublish(): void
    {
        $grants = $this->grantsFor(false);

        self::assertSame(['view' => true, 'add' => false, 'edit' => true, 'delete' => false, 'security' => false, 'live' => true], $grants);
    }

    public function testMemberWhoNeedsReviewHasNoLiveRight(): void
    {
        $grants = $this->grantsFor(true);

        self::assertFalse($grants['live']);
        self::assertTrue($grants['edit']);
    }

    public function testNothingHappensWithoutPage(): void
    {
        $manager = $this->createMock(AccessControlManagerInterface::class);
        $manager->expects(self::never())->method('setPermissions');

        (new MemberPageAccess($manager, self::PERMISSIONS))->apply(new Mitglied(new Account()));
    }

    /**
     * @return array<string, bool>
     */
    private function grantsFor(bool $reviewRequired): array
    {
        $mitglied = new Mitglied(new Account());
        $mitglied->setPageUuid('uuid-1')->setRoleId(7)->setReviewRequired($reviewRequired);

        $manager = $this->createMock(AccessControlManagerInterface::class);
        $manager->method('getPermissions')->willReturn([3 => ['view' => true]]);
        $saved = null;
        $manager->expects(self::once())->method('setPermissions')->willReturnCallback(
            static function (string $class, string $id, array $permissions) use (&$saved): void {
                self::assertSame(Page::class, $class);
                self::assertSame('uuid-1', $id);
                self::assertSame(['view' => true], $permissions[3]);
                $saved = $permissions[7];
            },
        );

        (new MemberPageAccess($manager, self::PERMISSIONS))->apply($mitglied);

        return $saved;
    }
}
