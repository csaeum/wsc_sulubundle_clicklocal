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
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use WSC\SuluClickLocal\Mail\MailBrand;
use WSC\SuluClickLocal\Mail\MailBrandExtension;
use WSC\SuluClickLocal\Mail\MailFactory;
use WSC\SuluClickLocal\Mail\MailTexts;
use WSC\SuluClickLocal\Service\MailTestSender;
use WSC\SuluClickLocal\Service\MemberInvitation;

final class MailTestSenderTest extends TestCase
{
    public function testEveryMailOfTheCatalogCanBeSentAsATest(): void
    {
        foreach (\array_keys(MailTexts::CATALOG) as $key) {
            $sent = [];
            $this->sender('absender@example.org', $sent)->send($key, 'admin@example.org');

            self::assertCount(1, $sent, $key);
            self::assertStringStartsWith('[Test] ', (string) $sent[0]->getSubject(), $key);
            self::assertSame('admin@example.org', $sent[0]->getTo()[0]->getAddress(), $key);
            self::assertSame('absender@example.org', $sent[0]->getFrom()[0]->getAddress(), $key);
            self::assertNotSame('', \trim((string) $sent[0]->getTextBody()), $key);
            self::assertStringNotContainsString('{', (string) $sent[0]->getSubject(), $key . ': placeholder left in the subject');
        }
    }

    public function testResultMailsShowAReasonOnlyWhenNotApproved(): void
    {
        $sent = [];
        $sender = $this->sender('absender@example.org', $sent);
        $sender->send('slide_result.freigegeben', 'a@example.org');
        $sender->send('slide_result.abgelehnt', 'a@example.org');

        self::assertStringNotContainsString('Begründung', (string) $sent[0]->getTextBody());
        self::assertStringContainsString('Begründung', (string) $sent[1]->getTextBody());
    }

    public function testWithoutSenderAddressItSaysWhatToSet(): void
    {
        $sent = [];
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Absenderadresse');
        $this->sender('', $sent)->send('review', 'a@example.org');
    }

    public function testUnknownMailIsRefused(): void
    {
        $sent = [];
        $this->expectException(\InvalidArgumentException::class);
        $this->sender('absender@example.org', $sent)->send('gibt-es-nicht', 'a@example.org');
    }

    public function testSendErrorBecomesARuntimeException(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new \RuntimeException('smtp down'));
        $sent = [];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('smtp down');
        $this->sender('absender@example.org', $sent, $mailer)->send('review', 'a@example.org');
    }

    /**
     * @param list<Email> $sent
     */
    private function sender(string $from, array &$sent, ?MailerInterface $mailer = null): MailTestSender
    {
        if (null === $mailer) {
            $mailer = $this->createStub(MailerInterface::class);
            $mailer->method('send')->willReturnCallback(static function (Email $email) use (&$sent): void {
                $sent[] = $email;
            });
        }
        $invitation = $this->createStub(MemberInvitation::class);
        $invitation->method('senderAddress')->willReturn($from);
        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn('https://example.org/admin/');

        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 2) . '/src/Resources/views', 'WSCSuluClickLocal');
        $twig = new Environment($loader, ['strict_variables' => true, 'autoescape' => 'name']);
        $twig->addExtension(new MailBrandExtension(new MailBrand('Verein', '', '', '', '')));

        return new MailTestSender($mailer, new MailFactory($twig), $invitation, $router);
    }
}
