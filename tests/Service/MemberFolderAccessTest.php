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

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\MediaBundle\Entity\Collection;
use Sulu\Component\Security\Authorization\AccessControl\AccessControlManagerInterface;
use WSC\SuluClickLocal\Service\MemberFolderAccess;

final class MemberFolderAccessTest extends TestCase
{
    public function testOnlyTheRoleOfTheMemberGetsRights(): void
    {
        $manager = $this->createMock(AccessControlManagerInterface::class);
        // Sulu reports the rights of the parent folder (all members may view) for a folder without own entries:
        // they must not end up on the new folder
        $manager->expects(self::never())->method('getPermissions');
        $manager->expects(self::once())->method('setPermissions')->with(
            Collection::class,
            '21',
            [7 => ['view' => true, 'add' => true, 'edit' => true, 'delete' => true, 'security' => false, 'live' => false]],
        );

        (new MemberFolderAccess($manager, ['view' => 64, 'add' => 32, 'edit' => 16, 'delete' => 8, 'security' => 4, 'live' => 2]))->grant(21, 7);
    }
}
