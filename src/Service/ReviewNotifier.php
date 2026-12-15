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

namespace WSC\SuluSchaufenster\Service;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Psr\Log\LoggerInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Twig\Environment;
use WSC\SuluSchaufenster\Admin\MitgliedAdmin;
use WSC\SuluSchaufenster\Admin\SlidePruefungAdmin;
use WSC\SuluSchaufenster\Entity\Mitglied;

/**
 * Tells the admins that a member who needs a review has saved a draft of the own page or has handed in a slide.
 * The admins are all enabled users whose role may see the members (pages) or review slides, so a new admin needs
 * no extra setting and no fixed address is stored. An extra address from the settings (parameter notify_address)
 * gets a copy.
 *
 * No mail storm: per kind (pages, slides) at most one mail every 15 minutes. What comes in during that time is
 * remembered by name and goes out in one summary mail, sent by the command schaufenster:pruefungen:melden
 * (cron job at the host). Without the cron job the summary stays out, the numbers in the admin menu still show it.
 */
class ReviewNotifier
{
    private const WINDOW_SECONDS = 900;

    private const KIND_PAGES = 'pages';

    private const KIND_SLIDES = 'slides';

    /**
     * @param array<string, int> $permissions the bit values of Sulu's permission types
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly MailerInterface $mailer,
        private readonly MemberInvitation $invitation,
        private readonly UrlGeneratorInterface $router,
        private readonly Environment $twig,
        private readonly CacheInterface $cache,
        private readonly LoggerInterface $logger,
        private readonly array $permissions,
        private readonly string $webspaceKey,
        private readonly string $locale,
        private readonly string $notifyAddress = '',
    ) {
    }

    /**
     * A member has saved a draft of the own page.
     *
     * @return int number of addresses the mail went to, 0 when nothing was sent now
     */
    public function notify(Mitglied $mitglied): int
    {
        if (null === $mitglied->getPageUuid()) {
            return 0;
        }
        $name = $mitglied->getAccount()->getName();
        $link = $this->adminLink() . '#/webspaces/' . $this->webspaceKey . '/pages/' . $this->locale . '/' . $mitglied->getPageUuid();

        return $this->announce(self::KIND_PAGES, MitgliedAdmin::SECURITY_CONTEXT, $name, 'Zu prüfen: Seite von ' . $name, '@WSCSuluSchaufenster/mail/review.txt.twig', ['organisation' => $name, 'link' => $link]);
    }

    /**
     * A member has handed in or changed a slide.
     *
     * @return int number of addresses the mail went to, 0 when nothing was sent now
     */
    public function notifySlides(Mitglied $mitglied): int
    {
        $name = $mitglied->getAccount()->getName();

        return $this->announce(self::KIND_SLIDES, SlidePruefungAdmin::SECURITY_CONTEXT, $name, 'Zu prüfen: Slide von ' . $name, '@WSCSuluSchaufenster/mail/slide_review.txt.twig', [
            'organisation' => $name,
            'link' => $this->adminLink() . '#/slides-pruefen',
        ]);
    }

    /**
     * Sends the summary of what came in while a mail was held back. Called by the command, nothing is sent while
     * the 15 minutes after the last mail run.
     *
     * @return array{pages: int, slides: int} number of members in the summary mail of each kind, 0 = none sent
     */
    public function sendSummaries(): array
    {
        return [
            self::KIND_PAGES => $this->summary(self::KIND_PAGES, MitgliedAdmin::SECURITY_CONTEXT, 'Seiten', '#/seiten-pruefen'),
            self::KIND_SLIDES => $this->summary(self::KIND_SLIDES, SlidePruefungAdmin::SECURITY_CONTEXT, 'Slides', '#/slides-pruefen'),
        ];
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function announce(string $kind, string $context, string $name, string $subject, string $template, array $vars): int
    {
        $sender = $this->invitation->senderAddress();
        $recipients = $this->recipients($context);
        if ('' === $sender || [] === $recipients) {
            return 0;
        }

        $sent = 0;
        $this->cache->get('wsc_schaufenster_review_' . $kind, function (ItemInterface $item) use ($sender, $recipients, $subject, $template, $vars, &$sent): bool {
            $item->expiresAfter(self::WINDOW_SECONDS);
            $this->mailer->send((new Email())->from($sender)->to(...$recipients)->subject($subject)->text($this->twig->render($template, $vars)));
            $sent = \count($recipients);

            return true;
        });

        if (0 === $sent) {
            $this->hold($kind, $name);
        }

        return $sent;
    }

    private function summary(string $kind, string $context, string $what, string $anchor): int
    {
        $names = $this->held($kind);
        $sender = $this->invitation->senderAddress();
        $recipients = $this->recipients($context);
        if ([] === $names || '' === $sender || [] === $recipients) {
            return 0;
        }

        $sent = 0;
        $this->cache->get('wsc_schaufenster_review_' . $kind, function (ItemInterface $item) use ($kind, $names, $sender, $recipients, $what, $anchor, &$sent): bool {
            $item->expiresAfter(self::WINDOW_SECONDS);
            $this->mailer->send(
                (new Email())
                    ->from($sender)
                    ->to(...$recipients)
                    ->subject('Zu prüfen: ' . $what . ' von ' . \count($names) . ' Mitgliedern')
                    ->text($this->twig->render('@WSCSuluSchaufenster/mail/review_summary.txt.twig', ['what' => $what, 'names' => $names, 'link' => $this->adminLink() . $anchor])),
            );
            $this->cache->delete('wsc_schaufenster_review_held_' . $kind);
            $sent = \count($names);

            return true;
        });

        return $sent;
    }

    private function hold(string $kind, string $name): void
    {
        $names = $this->held($kind);
        if (!\in_array($name, $names, true)) {
            $names[] = $name;
            $this->cache->delete('wsc_schaufenster_review_held_' . $kind);
            $this->cache->get('wsc_schaufenster_review_held_' . $kind, static fn (): array => $names);
        }
    }

    /**
     * @return list<string>
     */
    private function held(string $kind): array
    {
        /** @var list<string> $names */
        $names = $this->cache->get('wsc_schaufenster_review_held_' . $kind, static fn (): array => []);

        return $names;
    }

    private function adminLink(): string
    {
        return $this->router->generate('sulu_admin', [], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /**
     * The addresses of the admins who may see the area of the given security context (plus the extra address from
     * the configuration), for mails of other services.
     *
     * @return list<string>
     */
    public function adminAddresses(string $context): array
    {
        return $this->recipients($context);
    }

    /**
     * @return list<string>
     */
    private function recipients(string $context = MitgliedAdmin::SECURITY_CONTEXT): array
    {
        $addresses = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT u.email FROM se_users u'
            . ' JOIN se_user_roles ur ON ur.idUsers = u.id'
            . ' JOIN se_permissions p ON p.idRoles = ur.idRoles'
            . ' WHERE p.context = ? AND (p.permissions & ?) > 0 AND u.enabled = 1 AND u.email IS NOT NULL AND u.email <> \'\'',
            [$context, $this->permissions[PermissionTypes::VIEW]],
            [ParameterType::STRING, ParameterType::INTEGER],
        );
        if ('' !== $this->notifyAddress) {
            $addresses[] = $this->notifyAddress;
        }

        $valid = [];
        foreach (\array_unique(\array_map('strval', $addresses)) as $address) {
            if (false === \filter_var($address, \FILTER_VALIDATE_EMAIL)) {
                $this->logger->warning('Review notification skipped an invalid address: ' . $address);

                continue;
            }
            $valid[] = $address;
        }

        return $valid;
    }
}
