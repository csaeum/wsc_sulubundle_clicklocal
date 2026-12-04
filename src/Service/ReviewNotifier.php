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
 * Tells the admins that a member who needs a review has saved a draft of the own page. The admins are all
 * enabled users whose role may see the members (the same right that opens the member list), so a new admin
 * needs no extra setting and no fixed address is stored. One mail per member and hour, however often the draft
 * is saved, and an extra address from the settings (parameter notify_address) gets a copy.
 */
class ReviewNotifier
{
    private const THROTTLE_SECONDS = 3600;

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
     * @return int number of addresses the mail went to, 0 when nothing was sent
     */
    public function notify(Mitglied $mitglied): int
    {
        $sender = $this->invitation->senderAddress();
        if ('' === $sender || null === $mitglied->getPageUuid()) {
            return 0;
        }

        $recipients = $this->recipients();
        if ([] === $recipients) {
            return 0;
        }

        // The cache callback runs only for the first save in the hour, later saves find the stored value
        $sent = 0;
        $this->cache->get('wsc_schaufenster_review_' . $mitglied->getId(), function (ItemInterface $item) use ($mitglied, $sender, $recipients, &$sent): int {
            $item->expiresAfter(self::THROTTLE_SECONDS);

            $name = $mitglied->getAccount()->getName();
            $link = $this->router->generate('sulu_admin', [], UrlGeneratorInterface::ABSOLUTE_URL)
                . '#/webspaces/' . $this->webspaceKey . '/pages/' . $this->locale . '/' . $mitglied->getPageUuid();

            $this->mailer->send(
                (new Email())
                    ->from($sender)
                    ->to(...$recipients)
                    ->subject('Zu prüfen: Seite von ' . $name)
                    ->text($this->twig->render('@WSCSuluSchaufenster/mail/review.txt.twig', ['organisation' => $name, 'link' => $link])),
            );

            $sent = \count($recipients);

            return $sent;
        });

        return $sent;
    }

    /**
     * Tells the admins that a member who needs a review has handed in or changed a slide. The admins are the users
     * whose role may review slides. One mail per member and hour, however many slides are handed in.
     *
     * @return int number of addresses the mail went to, 0 when nothing was sent
     */
    public function notifySlides(Mitglied $mitglied): int
    {
        $sender = $this->invitation->senderAddress();
        $recipients = $this->recipients(SlidePruefungAdmin::SECURITY_CONTEXT);
        if ('' === $sender || [] === $recipients) {
            return 0;
        }

        $sent = 0;
        $this->cache->get('wsc_schaufenster_slide_review_' . $mitglied->getId(), function (ItemInterface $item) use ($mitglied, $sender, $recipients, &$sent): int {
            $item->expiresAfter(self::THROTTLE_SECONDS);

            $name = $mitglied->getAccount()->getName();
            $this->mailer->send(
                (new Email())
                    ->from($sender)
                    ->to(...$recipients)
                    ->subject('Zu prüfen: Slide von ' . $name)
                    ->text($this->twig->render('@WSCSuluSchaufenster/mail/slide_review.txt.twig', [
                        'organisation' => $name,
                        'link' => $this->router->generate('sulu_admin', [], UrlGeneratorInterface::ABSOLUTE_URL) . '#/slides-pruefen',
                    ])),
            );

            $sent = \count($recipients);

            return $sent;
        });

        return $sent;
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
