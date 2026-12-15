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
use WSC\SuluSchaufenster\Admin\MonitorAdmin;
use WSC\SuluSchaufenster\Entity\Monitor;

/**
 * Tells the admins by one mail when monitors have stopped asking for their page. A monitor is announced once per
 * outage: it is marked, and the mark is cleared when the monitor asks for its page again.
 */
class MonitorOutage
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MailerInterface $mailer,
        private readonly MemberInvitation $invitation,
        private readonly ReviewNotifier $recipients,
        private readonly MonitorStatus $status,
        private readonly UrlGeneratorInterface $router,
        private readonly Environment $twig,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return list<Monitor> switched-on monitors that were seen before, count as offline now and were not announced yet
     */
    public function due(\DateTimeImmutable $now): array
    {
        /** @var list<Monitor> $monitors */
        $monitors = $this->entityManager->createQueryBuilder()
            ->select('m')
            ->from(Monitor::class, 'm')
            ->where('m.active = true')
            ->andWhere('m.lastSeenAt IS NOT NULL')
            ->andWhere('m.outageNotifiedAt IS NULL')
            ->orderBy('m.name', 'ASC')
            ->getQuery()
            ->getResult();

        return \array_values(\array_filter(
            $monitors,
            fn (Monitor $monitor): bool => MonitorStatus::OFFLINE === $this->status->of($monitor->getLastSeenAt(), $monitor->isActive(), $now)['state'],
        ));
    }

    /**
     * @return array{monitors: int, failed: bool} monitors named in the mail (0 = nothing to tell, or no sender or
     *                                            recipient yet); a failed mail is tried again at the next call
     */
    public function notify(\DateTimeImmutable $now): array
    {
        $result = ['monitors' => 0, 'failed' => false];
        $due = $this->due($now);
        $sender = $this->invitation->senderAddress();
        $to = $this->recipients->adminAddresses(MonitorAdmin::SECURITY_CONTEXT);
        if ([] === $due || '' === $sender || [] === $to) {
            return $result;
        }

        $rows = [];
        foreach ($due as $monitor) {
            $seen = $monitor->getLastSeenAt();
            $rows[] = [
                'name' => $monitor->getName(),
                'since' => $seen?->format('d.m.Y H:i'),
                'duration' => $this->status->duration((int) $this->status->of($seen, true, $now)['offlineSeconds']),
            ];
        }

        try {
            $this->mailer->send(
                (new Email())
                    ->from($sender)
                    ->to(...$to)
                    ->subject(1 === \count($due) ? 'Monitor offline: ' . $due[0]->getName() : 'Monitore offline: ' . \count($due) . ' Monitore')
                    ->text($this->twig->render('@WSCSuluSchaufenster/mail/monitor_outage.txt.twig', [
                        'monitors' => $rows,
                        'link' => $this->router->generate('sulu_admin', [], UrlGeneratorInterface::ABSOLUTE_URL) . '#/monitore',
                    ])),
            );
        } catch (\Throwable $e) {
            $this->logger->error('Monitor outage mail failed: ' . $e->getMessage());

            return ['monitors' => 0, 'failed' => true];
        }

        foreach ($due as $monitor) {
            $monitor->markOutageNotified($now);
        }
        $this->entityManager->flush();

        return ['monitors' => \count($due), 'failed' => false];
    }
}
