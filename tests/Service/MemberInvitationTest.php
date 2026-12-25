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

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Sulu\Bundle\SecurityBundle\Util\TokenGeneratorInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;
use WSC\SuluClickLocal\Mail\MailFactory;
use WSC\SuluClickLocal\Service\MemberInvitation;

final class MemberInvitationTest extends TestCase
{
    public function testTokenIsStoredHashedLikeSuluAndTheLinkCarriesThePlainToken(): void
    {
        $user = new User();

        $link = $this->invitation()->prepare($user);

        self::assertSame('https://example.com/admin/#/?forgotPasswordToken=plain-token', $link);
        self::assertSame(\hash('sha256', 'secret%plain-token'), $user->getPasswordResetToken());
    }

    public function testTokenIsValidForTheConfiguredTime(): void
    {
        $user = new User();

        $this->invitation()->prepare($user);

        $expires = $user->getPasswordResetTokenExpiresAt();
        self::assertInstanceOf(\DateTimeInterface::class, $expires);
        $days = (int) (new \DateTimeImmutable())->diff(\DateTimeImmutable::createFromInterface($expires))->format('%a');
        self::assertContains($days, [13, 14]);
    }

    public function testSenderComesFromTheOwnSettingFirst(): void
    {
        self::assertSame('own@example.com', $this->invitation('own@example.com', 'sulu@example.com')->senderAddress());
    }

    public function testSenderFallsBackToSulusSetting(): void
    {
        self::assertSame('sulu@example.com', $this->invitation('', 'sulu@example.com')->senderAddress());
    }

    public function testNoSenderIsGuessed(): void
    {
        self::assertSame('', $this->invitation('', '')->senderAddress());
        self::assertSame('', $this->invitation('kein-mail', 'auch-nicht')->senderAddress());
    }

    private function invitation(string $own = '', string $sulu = 'no-reply@example.com'): MemberInvitation
    {
        $tokenGenerator = $this->createStub(TokenGeneratorInterface::class);
        $tokenGenerator->method('generateToken')->willReturn('plain-token');
        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn('https://example.com/admin/');

        return new MemberInvitation(
            $this->createStub(EntityManagerInterface::class),
            $tokenGenerator,
            $this->createStub(MailerInterface::class),
            $router,
            new MailFactory($this->createStub(Environment::class)),
            'secret',
            $sulu,
            'P14D',
            $own,
        );
    }
}
