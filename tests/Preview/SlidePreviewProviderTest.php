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

namespace WSC\SuluSchaufenster\Tests\Preview;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\PreviewBundle\Preview\PreviewContext;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Sulu\Bundle\ContactBundle\Entity\Account;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Entity\Slide;
use WSC\SuluSchaufenster\Preview\SlidePreviewProvider;
use WSC\SuluSchaufenster\Service\MemberAccountResolver;

final class SlidePreviewProviderTest extends TestCase
{
    public function testOwnSlideGivesDefaultsWithTheMemberFromTheLogin(): void
    {
        $own = $this->member(4);
        $slide = (new Slide($own, 12))->apply('Angebot', 12, true, null, null, true, false, false);

        $defaults = $this->provider($own, $slide)->getDefaults(new PreviewContext('8', 'de'));

        self::assertSame(4, $defaults['mitgliedId']);
        self::assertSame(12, $defaults['mediaId']);
        self::assertSame('Angebot', $defaults['title']);
        self::assertStringEndsWith('SlidePreviewController::preview', $defaults['_controller']);
    }

    public function testSlideOfAnotherMemberIsRefused(): void
    {
        $slide = (new Slide($this->member(5), 12))->apply('Fremd', 12, true, null, null, true, false, false);

        $this->expectException(AccessDeniedException::class);
        $this->provider($this->member(4), $slide)->getDefaults(new PreviewContext('8', 'de'));
    }

    public function testNoMemberAndNoSlideAreRefused(): void
    {
        $this->expectException(AccessDeniedException::class);
        $this->provider(null, null)->getDefaults(new PreviewContext('8', 'de'));
    }

    public function testFormDataChangesOnlyWhatTheFormOwnsNeverTheMember(): void
    {
        $provider = $this->provider($this->member(4), null);
        $defaults = ['mitgliedId' => 4, 'title' => 'Alt', 'mediaId' => 1, 'monitorIds' => [1]];

        $result = $provider->updateValues(new PreviewContext('8', 'de'), $defaults, [
            'title' => '  Neu  ',
            'image' => ['id' => '9'],
            'monitors' => [['id' => 2], 3, 'x', 0],
            'mitgliedId' => 99,
        ]);

        self::assertSame(4, $result['mitgliedId']);
        self::assertSame('Neu', $result['title']);
        self::assertSame(9, $result['mediaId']);
        self::assertSame([2, 3], $result['monitorIds']);
    }

    private function member(int $id): Mitglied
    {
        $member = new Mitglied(new Account());
        (new \ReflectionProperty($member, 'id'))->setValue($member, $id);

        return $member;
    }

    private function provider(?Mitglied $logged, ?Slide $slide): SlidePreviewProvider
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willReturn($slide);
        $entityManager->method('getRepository')->willReturn($this->createStub(EntityRepository::class));

        $accounts = $this->createStub(MemberAccountResolver::class);
        $accounts->method('findMitglied')->willReturn($logged);

        $tokens = new TokenStorage();
        $user = new User();
        $tokens->setToken(new UsernamePasswordToken($user, 'admin', []));

        return new SlidePreviewProvider($entityManager, $tokens, $this->createStub(SecurityCheckerInterface::class), $accounts);
    }
}
