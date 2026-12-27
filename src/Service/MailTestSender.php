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

namespace WSC\SuluClickLocal\Service;

use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use WSC\SuluClickLocal\Mail\MailFactory;
use WSC\SuluClickLocal\Mail\MailTexts;

/**
 * Sends one mail with sample values to one address, so an admin sees how the texts and the brand look in a mail
 * program. It uses the real templates and the saved settings, and it marks the subject as a test.
 */
class MailTestSender
{
    private const SAMPLE = [
        'organisation' => 'Beispiel-Geschäft',
        'titel' => 'Sommer-Aktion',
        'ablauf' => '31.12.2026 18:00',
        'was' => 'Slides',
        'anzahl' => '3',
        'name' => 'Schaufenster am Rathaus',
    ];

    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly MailFactory $mails,
        private readonly MemberInvitation $invitation,
        private readonly UrlGeneratorInterface $router,
    ) {
    }

    /**
     * @throws \InvalidArgumentException for a mail that does not exist
     * @throws \RuntimeException         when no sender address is set or the mail cannot be sent
     */
    public function send(string $key, string $to): void
    {
        $entry = MailTexts::CATALOG[$key] ?? throw new \InvalidArgumentException('Diese Mail gibt es nicht.');
        $sender = $this->invitation->senderAddress();
        if ('' === $sender) {
            throw new \RuntimeException('Es ist keine Absenderadresse eingestellt: Parameter wsc_sulu_clicklocal.mail_sender (oder sulu_security.reset_password.mail.sender) setzen.');
        }

        $placeholders = \array_intersect_key(self::SAMPLE, \array_flip($entry['placeholders']));
        $email = $this->mails->fill((new Email())->from($sender)->to($to), $key, $this->vars($key), $placeholders);
        $email->subject('[Test] ' . $email->getSubject());

        try {
            $this->mailer->send($email);
        } catch (\Throwable $e) {
            throw new \RuntimeException('Die Testmail konnte nicht gesendet werden: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function vars(string $key): array
    {
        $link = $this->router->generate('sulu_admin', [], UrlGeneratorInterface::ABSOLUTE_URL) . '#/';
        $variant = \explode('.', $key, 2)[1] ?? '';

        return match (MailTexts::template($key)) {
            'invitation' => ['user' => ['contact' => ['firstName' => 'Erika', 'lastName' => 'Beispiel']], 'organisation' => self::SAMPLE['organisation'], 'link' => $link, 'validity' => 'P1D'],
            'slide_result' => ['organisation' => self::SAMPLE['organisation'], 'title' => self::SAMPLE['titel'], 'action' => $variant, 'reason' => 'freigegeben' === $variant ? null : 'Das ist ein Beispiel für eine Begründung.', 'link' => $link],
            'page_result' => ['organisation' => self::SAMPLE['organisation'], 'action' => $variant, 'reason' => 'freigegeben' === $variant ? null : 'Das ist ein Beispiel für eine Begründung.', 'link' => $link],
            'slide_expired' => ['organisation' => self::SAMPLE['organisation'], 'title' => self::SAMPLE['titel'], 'validTo' => self::SAMPLE['ablauf'], 'link' => $link],
            'review_summary' => ['what' => self::SAMPLE['was'], 'names' => ['Beispiel-Geschäft', 'Zweites Geschäft', 'Drittes Geschäft'], 'link' => $link],
            'monitor_outage' => ['monitors' => [['name' => self::SAMPLE['name'], 'since' => '27.12.2026 08:00', 'duration' => '2 Stunden']], 'link' => $link],
            default => ['organisation' => self::SAMPLE['organisation'], 'link' => $link],
        };
    }
}
