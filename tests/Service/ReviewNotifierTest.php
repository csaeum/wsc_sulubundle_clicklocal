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
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ContactBundle\Entity\Account;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;
use WSC\SuluClickLocal\Entity\Mitglied;
use WSC\SuluClickLocal\Mail\MailFactory;
use WSC\SuluClickLocal\Service\MemberInvitation;
use WSC\SuluClickLocal\Service\ReviewNotifier;

final class ReviewNotifierTest extends TestCase
{
    /**
     * @param list<string> $admins
     */
    private function notifier(MailerInterface $mailer, array $admins, string $sender = 'info@example.org', string $extra = '', ?ArrayAdapter $cache = null, ?Environment $twig = null): ReviewNotifier
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchFirstColumn')->willReturn($admins);
        $invitation = $this->createStub(MemberInvitation::class);
        $invitation->method('senderAddress')->willReturn($sender);
        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn('https://example.org/admin');
        if (null === $twig) {
            $twig = $this->createStub(Environment::class);
            $twig->method('render')->willReturn('Text');
        }

        return new ReviewNotifier($connection, $mailer, $invitation, $router, new MailFactory($twig), $cache ?? new ArrayAdapter(), new \Psr\Log\NullLogger(), ['view' => 64], 'website', 'de', $extra);
    }

    private function member(string $name = 'Blumen Rosa'): Mitglied
    {
        $account = new Account();
        $account->setName($name);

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

    public function testSecondSaveInTheWindowSendsNothing(): void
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

    public function testSlideNoticeGoesToTheAdminsAndOnlyOncePerWindow(): void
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

    public function testHeldNoticesGoOutInOneSummaryAfterTheWindow(): void
    {
        $subjects = [];
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(static function (Email $mail) use (&$subjects): void {
            $subjects[] = (string) $mail->getSubject();
        });
        $cache = new ArrayAdapter();
        $notifier = $this->notifier($mailer, ['a@example.org'], cache: $cache);

        $notifier->notifySlides($this->member());
        $notifier->notifySlides($this->member('Bäckerei Brot'));
        $notifier->notifySlides($this->member('Café Kaffee'));
        self::assertCount(1, $subjects, 'only the first one is mailed at once');

        self::assertSame(['pages' => 0, 'slides' => 0], $notifier->sendSummaries(), 'nothing while the window runs');
    }

    public function testSummaryListsTheHeldMembers(): void
    {
        $mails = [];
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(static function (Email $mail) use (&$mails): void {
            $mails[] = $mail;
        });
        $twig = $this->createStub(Environment::class);
        $rendered = [];
        $twig->method('render')->willReturnCallback(static function (string $template, array $vars) use (&$rendered): string {
            $rendered[] = [$template, $vars];

            return 'Text';
        });
        $cache = new ArrayAdapter();
        $notifier = $this->notifier($mailer, ['a@example.org'], cache: $cache, twig: $twig);

        $notifier->notifySlides($this->member());
        $notifier->notifySlides($this->member('Bäckerei Brot'));
        $notifier->notifySlides($this->member('Bäckerei Brot'));
        $notifier->notifySlides($this->member('Café Kaffee'));
        $cache->delete('wsc_clicklocal_review_slides');

        self::assertSame(['pages' => 0, 'slides' => 2], $notifier->sendSummaries());
        self::assertCount(2, $mails);
        self::assertStringContainsString('2 Mitgliedern', (string) $mails[1]->getSubject());
        $last = \end($rendered);
        self::assertIsArray($last);
        self::assertSame(['Bäckerei Brot', 'Café Kaffee'], $last[1]['names']);

        $cache->delete('wsc_clicklocal_review_slides');
        self::assertSame(['pages' => 0, 'slides' => 0], $notifier->sendSummaries(), 'the summary goes out once');
    }
}
