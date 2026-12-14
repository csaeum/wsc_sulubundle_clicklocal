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

namespace WSC\SuluSchaufenster\Tests\Twig;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ContactBundle\Entity\Account;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Twig\MemberFormExtension;

final class MemberFormExtensionTest extends TestCase
{
    public function testReturnsTheFormIdOfTheMemberOfThePage(): void
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->expects(self::once())->method('findOneBy')->with(['pageUuid' => 'uuid-1'])->willReturn((new Mitglied(new Account()))->setFormId(5));
        $manager = $this->createStub(EntityManagerInterface::class);
        $manager->method('getRepository')->willReturn($repository);

        $extension = new MemberFormExtension($manager);

        self::assertSame(5, $extension->contactFormId('uuid-1'));
        // asked once per request only
        self::assertSame(5, $extension->contactFormId('uuid-1'));
    }

    public function testNullForPagesWithoutMemberAndWithoutUuid(): void
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findOneBy')->willReturn(null);
        $manager = $this->createStub(EntityManagerInterface::class);
        $manager->method('getRepository')->willReturn($repository);
        $extension = new MemberFormExtension($manager);

        self::assertNull($extension->contactFormId('other'));
        self::assertNull($extension->contactFormId(null));
        self::assertNull($extension->contactFormId(''));
    }
}
