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
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Entity\Protokoll;
use WSC\SuluSchaufenster\Entity\ProtokollAktion;
use WSC\SuluSchaufenster\Entity\Slide;
use WSC\SuluSchaufenster\Entity\SlideMonitor;
use WSC\SuluSchaufenster\Entity\SlideStatus;

/**
 * The admin's review of member slides (issues #22, #23, #43): approve, reject with a reason, or block a slide that
 * runs. Every decision is written to the log and the member gets a mail with the result; a mail that cannot be
 * sent never undoes the decision, it is only logged. Slides of the community are never reviewed.
 */
class SlideReview
{
    public const APPROVE = 'freigeben';

    public const REJECT = 'ablehnen';

    public const BLOCK = 'sperren';

    private const STATUS_LABELS = [
        'entwurf' => 'Entwurf',
        'zur_pruefung' => 'In Prüfung',
        'freigegeben' => 'Freigegeben',
        'abgelehnt' => 'Abgelehnt oder gesperrt',
    ];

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
     * Slides of members that are not drafts: the ones in review first, then the newest changes.
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function list(int $page, int $limit): array
    {
        $limit = \max(1, \min(100, $limit));

        /** @var list<Slide> $slides */
        $slides = $this->entityManager->createQueryBuilder()
            ->select('s')
            ->addSelect('CASE WHEN s.status = :pending THEN 0 ELSE 1 END AS HIDDEN priority')
            ->from(Slide::class, 's')
            ->where('s.mitglied IS NOT NULL')
            ->andWhere('s.status <> :draft')
            ->setParameter('pending', SlideStatus::ZurPruefung->value)
            ->setParameter('draft', SlideStatus::Entwurf->value)
            ->orderBy('priority', 'ASC')
            ->addOrderBy('s.updatedAt', 'DESC')
            ->addOrderBy('s.id', 'DESC')
            ->setFirstResult((\max(1, $page) - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $total = (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(s.id)')
            ->from(Slide::class, 's')
            ->where('s.mitglied IS NOT NULL')
            ->andWhere('s.status <> :draft')
            ->setParameter('draft', SlideStatus::Entwurf->value)
            ->getQuery()
            ->getSingleScalarResult();

        return ['items' => \array_map($this->toListItem(...), $slides), 'total' => $total];
    }

    /**
     * A slide of a member that is not a draft (a draft is not handed in yet, a community slide is not reviewed).
     */
    public function find(int $id): ?Slide
    {
        $slide = $this->entityManager->find(Slide::class, $id);

        return $slide instanceof Slide && !$slide->isCommunity() && SlideStatus::Entwurf !== $slide->getStatus() ? $slide : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Slide $slide): array
    {
        return [
            'id' => $slide->getId(),
            'organisation' => $slide->getMitglied()?->getAccount()->getName(),
            'title' => $slide->getTitle(),
            'image' => ['id' => $slide->getMediaId()],
            'monitorNames' => $this->monitorNames($slide),
            'statusLabel' => self::STATUS_LABELS[$slide->getStatus()->value],
            'rejectionReason' => $slide->getRejectionReason(),
            'validFrom' => $slide->getValidFrom()?->format(\DATE_ATOM),
            'validTo' => $slide->getValidTo()?->format(\DATE_ATOM),
            'decision' => null,
            'reason' => '',
        ];
    }

    /**
     * @param string $decision one of APPROVE, REJECT, BLOCK
     *
     * @throws \InvalidArgumentException a message for the admin
     */
    public function decide(Slide $slide, string $decision, string $reason, int $userId, string $userName): Protokoll
    {
        $mitglied = $slide->getMitglied();
        if (null === $mitglied) {
            throw new \InvalidArgumentException('Slides der Gemeinschaft werden nicht geprüft.');
        }
        $reason = \trim($reason);
        $status = $slide->getStatus();
        $now = new \DateTimeImmutable();

        switch ($decision) {
            case self::APPROVE:
                if (SlideStatus::ZurPruefung !== $status && SlideStatus::Abgelehnt !== $status) {
                    throw new \InvalidArgumentException('Diese Slide ist schon freigegeben oder noch ein Entwurf.');
                }
                $slide->approve($userId, $now);
                $action = ProtokollAktion::Freigegeben;
                break;
            case self::REJECT:
                if (SlideStatus::ZurPruefung !== $status) {
                    throw new \InvalidArgumentException('Ablehnen geht nur bei einer Slide in Prüfung. Eine laufende Slide wird gesperrt.');
                }
                $slide->reject($reason, $userId, $now);
                $action = ProtokollAktion::Abgelehnt;
                break;
            case self::BLOCK:
                if (SlideStatus::Freigegeben !== $status && SlideStatus::ZurPruefung !== $status) {
                    throw new \InvalidArgumentException('Gesperrt werden kann nur eine freigegebene Slide oder eine in Prüfung.');
                }
                $slide->reject($reason, $userId, $now);
                $action = ProtokollAktion::Gesperrt;
                break;
            default:
                throw new \InvalidArgumentException('Bitte eine Entscheidung wählen.');
        }

        $entry = new Protokoll($mitglied, Protokoll::TYPE_SLIDE, (int) $slide->getId(), $slide->getTitle(), $action, $userId, $userName, '' === $reason ? null : $reason);
        $this->entityManager->wrapInTransaction(function () use ($entry): void {
            $this->entityManager->persist($entry);
            $this->entityManager->flush();
        });

        try {
            $this->tellMember($mitglied, $slide, $action, '' === $reason ? null : $reason);
        } catch (\Throwable $e) {
            $this->logger->error('Mail about the slide decision failed: ' . $e->getMessage(), ['slide' => $slide->getId()]);
        }

        return $entry;
    }

    private function tellMember(Mitglied $mitglied, Slide $slide, ProtokollAktion $action, ?string $reason): void
    {
        $sender = $this->invitation->senderAddress();
        $recipients = [];
        foreach ($this->users->of($mitglied) as $user) {
            $email = (string) $user->getEmail();
            if (false !== \filter_var($email, \FILTER_VALIDATE_EMAIL)) {
                $recipients[] = $email;
            }
        }
        if ('' === $sender || [] === $recipients) {
            return;
        }

        $subject = match ($action) {
            ProtokollAktion::Freigegeben => 'Ihre Slide läuft: ' . $slide->getTitle(),
            ProtokollAktion::Abgelehnt => 'Ihre Slide wurde abgelehnt: ' . $slide->getTitle(),
            ProtokollAktion::Gesperrt => 'Ihre Slide wurde gesperrt: ' . $slide->getTitle(),
        };
        $this->mailer->send(
            (new Email())
                ->from($sender)
                ->to(...\array_values(\array_unique($recipients)))
                ->subject($subject)
                ->text($this->twig->render('@WSCSuluSchaufenster/mail/slide_result.txt.twig', [
                    'organisation' => $mitglied->getAccount()->getName(),
                    'title' => $slide->getTitle(),
                    'action' => $action->value,
                    'reason' => $reason,
                    'link' => $this->router->generate('sulu_admin', [], UrlGeneratorInterface::ABSOLUTE_URL) . '#/meine-slides/' . $slide->getId(),
                ])),
        );
    }

    private function monitorNames(Slide $slide): string
    {
        /** @var list<SlideMonitor> $links */
        $links = $this->entityManager->getRepository(SlideMonitor::class)->findBy(['slide' => $slide]);
        $names = \array_map(static fn (SlideMonitor $link): string => $link->getMonitor()->getName(), $links);
        \sort($names);

        return \implode(', ', $names);
    }

    /**
     * @return array<string, mixed>
     */
    private function toListItem(Slide $slide): array
    {
        return [
            'id' => $slide->getId(),
            'organisation' => $slide->getMitglied()?->getAccount()->getName(),
            'title' => $slide->getTitle(),
            'statusLabel' => self::STATUS_LABELS[$slide->getStatus()->value],
            'monitorNames' => $this->monitorNames($slide),
            'updated' => $slide->getUpdatedAt()->format(\DATE_ATOM),
        ];
    }
}
