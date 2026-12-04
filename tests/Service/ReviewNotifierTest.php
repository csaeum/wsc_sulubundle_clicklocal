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

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ContactBundle\Entity\Account;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Service\MemberInvitation;
use WSC\SuluSchaufenster\Service\ReviewNotifier;

final class ReviewNotifierTest extends TestCase
{
    /**
     * @param list<string> $admins
     */
    private function notifier(MailerInterface $mailer, array $admins, string $sender = 'info@example.org', string $extra = ''): ReviewNotifier
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchFirstColumn')->willReturn($admins);
        $invitation = $this->createStub(MemberInvitation::class);
        $invitation->method('senderAddress')->willReturn($sender);
        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn('https://example.org/admin');
        $twig = $this->createStub(Environment::class);
        $twig->method('render')->willReturn('Text');

        return new ReviewNotifier($connection, $mailer, $invitation, $router, $twig, new ArrayAdapter(), new \Psr\Log\NullLogger(), ['view' => 64], 'website', 'de', $extra);
    }

    private function member(): Mitglied
    {
        $account = new Account();
        $account->setName('Blumen Rosa');

        return (new Mitglied($account))->setPageUuid('uuid-1');
    }

    public function testAllAdminsGetOneMailAndTheExtraAddress(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->willReturnCallback(static function (Email $mail): void {
            self::assertCount(3, $mail->getTo());
            self::assertStringContainsString('Blumen Rosa', (string) $mail->getSubject());
        });

        self::assertSame(3, $this->notifier($mailer, ['a@example.org', 'b@example.org', 'kaputt'], extra: 'team@example.org')->notify($this->member()));
    }

    public function testSecondSaveInTheSameHourSendsNothing(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send');
        $notifier = $this->notifier($mailer, ['a@example.org']);

        self::assertSame(1, $notifier->notify($this->member()));
        self::assertSame(0, $notifier->notify($this->member()));
    }

    public function testNothingIsSentWithoutSenderOrAdmins(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');

        self::assertSame(0, $this->notifier($mailer, ['a@example.org'], sender: '')->notify($this->member()));
        self::assertSame(0, $this->notifier($mailer, [])->notify($this->member()));
    }

    public function testSlideNoticeGoesToTheAdminsAndOnlyOncePerHour(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->willReturnCallback(static function (Email $mail): void {
            self::assertStringContainsString('Slide von Blumen Rosa', (string) $mail->getSubject());
        });
        $notifier = $this->notifier($mailer, ['a@example.org'], extra: 'team@example.org');

        self::assertSame(2, $notifier->notifySlides($this->member()));
        self::assertSame(0, $notifier->notifySlides($this->member()));
    }

    public function testSlideNoticeIsIndependentOfThePageNotice(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::exactly(2))->method('send');
        $notifier = $this->notifier($mailer, ['a@example.org']);

        self::assertSame(1, $notifier->notify($this->member()));
        self::assertSame(1, $notifier->notifySlides($this->member()));
    }
}
