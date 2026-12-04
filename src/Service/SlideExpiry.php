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

use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;
use WSC\SuluSchaufenster\Entity\MitgliedStatus;
use WSC\SuluSchaufenster\Entity\Slide;
use WSC\SuluSchaufenster\Entity\SlideStatus;

/**
 * Tells a member once when an approved slide has run out (issue #25). The playlist needs no job for this: it
 * asks for the time frame at every request, so an expired slide is gone from the monitors at once. Only the
 * notice needs a regular call, the command schaufenster:slides:ablauf-melden (cron job at the host).
 */
class SlideExpiry
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MailerInterface $mailer,
        private readonly MemberInvitation $invitation,
        private readonly MemberUsers $users,
        private readonly UrlGeneratorInterface $router,
        private readonly Environment $twig,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return list<Slide> approved, switched-on slides of active members whose time frame has ended and who were not told yet
     */
    public function due(\DateTimeImmutable $now): array
    {
        /** @var list<Slide> $slides */
        $slides = $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(Slide::class, 's')
            ->join('s.mitglied', 'm')
            ->where('s.status = :status')
            ->andWhere('s.active = true')
            ->andWhere('s.validTo < :now')
            ->andWhere('s.expiredNotifiedAt IS NULL')
            ->andWhere('m.status = :member')
            ->setParameter('status', SlideStatus::Freigegeben->value)
            ->setParameter('now', $now)
            ->setParameter('member', MitgliedStatus::Aktiv)
            ->orderBy('s.validTo', 'ASC')
            ->getQuery()
            ->getResult();

        return $slides;
    }

    /**
     * @return array{sent: int, failed: int} a member without a usable address counts as sent (nothing to do), a failed mail is tried again at the next call
     */
    public function notify(\DateTimeImmutable $now): array
    {
        $sender = $this->invitation->senderAddress();
        $result = ['sent' => 0, 'failed' => 0];
        if ('' === $sender) {
            return $result;
        }

        foreach ($this->due($now) as $slide) {
            $member = $slide->getMitglied();
            if (null === $member) {
                continue;
            }

            $recipients = [];
            foreach ($this->users->of($member) as $user) {
                $email = (string) $user->getEmail();
                if (false !== \filter_var($email, \FILTER_VALIDATE_EMAIL)) {
                    $recipients[] = $email;
                }
            }

            try {
                if ([] !== $recipients) {
                    $this->mailer->send(
                        (new Email())
                            ->from($sender)
                            ->to(...\array_values(\array_unique($recipients)))
                            ->subject('Ihre Slide ist abgelaufen: ' . $slide->getTitle())
                            ->text($this->twig->render('@WSCSuluSchaufenster/mail/slide_expired.txt.twig', [
                                'organisation' => $member->getAccount()->getName(),
                                'title' => $slide->getTitle(),
                                'validTo' => $slide->getValidTo()?->format('d.m.Y H:i'),
                                'link' => $this->router->generate('sulu_admin', [], UrlGeneratorInterface::ABSOLUTE_URL) . '#/meine-slides/' . $slide->getId(),
                            ])),
                    );
                }
                $slide->markExpiredNotified($now);
                $this->entityManager->flush();
                ++$result['sent'];
            } catch (\Throwable $e) {
                $this->logger->error('Expiry notice failed: ' . $e->getMessage(), ['slide' => $slide->getId()]);
                ++$result['failed'];
            }
        }

        return $result;
    }
}
