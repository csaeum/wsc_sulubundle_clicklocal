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
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Sulu\Bundle\ContactBundle\Entity\Account;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;
use WSC\SuluClickLocal\Entity\Mitglied;
use WSC\SuluClickLocal\Entity\Slide;
use WSC\SuluClickLocal\Mail\MailFactory;
use WSC\SuluClickLocal\Service\MemberInvitation;
use WSC\SuluClickLocal\Service\MemberUsers;
use WSC\SuluClickLocal\Service\SlideExpiry;

final class SlideExpiryTest extends TestCase
{
    public function testTheMemberGetsOneMailAndTheSlideIsMarked(): void
    {
        $slide = $this->slide();
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->willReturnCallback(static function (Email $mail): void {
            self::assertSame('kontakt@example.org', $mail->getTo()[0]->getAddress());
            self::assertStringContainsString('Sommerfest', (string) $mail->getSubject());
        });
        $now = new \DateTimeImmutable('2026-12-25');

        $result = $this->expiry([$slide], $mailer)->notify($now);

        self::assertSame(['sent' => 1, 'failed' => 0], $result);
        self::assertSame($now, $slide->getExpiredNotifiedAt());
    }

    public function testAFailedMailIsLoggedAndTriedAgainLater(): void
    {
        $slide = $this->slide();
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new \RuntimeException('smtp down'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        $result = $this->expiry([$slide], $mailer, logger: $logger)->notify(new \DateTimeImmutable('2026-12-25'));

        self::assertSame(['sent' => 0, 'failed' => 1], $result);
        self::assertNull($slide->getExpiredNotifiedAt(), 'not marked, so the next run tries again');
    }

    public function testWithoutAUsableAddressTheSlideIsMarkedWithoutAMail(): void
    {
        $slide = $this->slide();
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');

        $result = $this->expiry([$slide], $mailer, memberMail: 'kaputt')->notify(new \DateTimeImmutable('2026-12-25'));

        self::assertSame(['sent' => 1, 'failed' => 0], $result);
        self::assertNotNull($slide->getExpiredNotifiedAt());
    }

    public function testWithoutASenderNothingHappens(): void
    {
        $slide = $this->slide();
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');

        $result = $this->expiry([$slide], $mailer, sender: '')->notify(new \DateTimeImmutable('2026-12-25'));

        self::assertSame(['sent' => 0, 'failed' => 0], $result);
        self::assertNull($slide->getExpiredNotifiedAt());
    }

    private function slide(): Slide
    {
        $account = new Account();
        $account->setName('Blumen Rosa');
        $slide = new Slide(new Mitglied($account), 7);
        $slide->apply('Sommerfest', 7, true, null, new \DateTimeImmutable('2026-12-24'), true, false, false);

        return $slide;
    }

    /**
     * @param list<Slide> $due
     */
    private function expiry(array $due, MailerInterface $mailer, string $memberMail = 'kontakt@example.org', string $sender = 'info@example.org', ?LoggerInterface $logger = null): SlideExpiry
    {
        $query = $this->createStub(Query::class);
        $query->method('getResult')->willReturn($due);
        $builder = $this->createStub(QueryBuilder::class);
        foreach (['select', 'from', 'join', 'where', 'andWhere', 'setParameter', 'orderBy'] as $method) {
            $builder->method($method)->willReturnSelf();
        }
        $builder->method('getQuery')->willReturn($query);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('createQueryBuilder')->willReturn($builder);

        $invitation = $this->createStub(MemberInvitation::class);
        $invitation->method('senderAddress')->willReturn($sender);
        $users = $this->createStub(MemberUsers::class);
        $user = new User();
        $user->setEmail($memberMail);
        $users->method('of')->willReturn([$user]);
        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn('https://example.org/admin');
        $twig = $this->createStub(Environment::class);
        $twig->method('render')->willReturn('Text');

        return new SlideExpiry($entityManager, $mailer, $invitation, $users, $router, new MailFactory($twig), $logger ?? $this->createStub(LoggerInterface::class));
    }
}
