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
use Sulu\Messenger\Infrastructure\Symfony\Messenger\FlushMiddleware\EnableFlushStamp;
use Sulu\Page\Application\Message\ApplyWorkflowTransitionPageMessage;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Entity\MitgliedStatus;
use WSC\SuluSchaufenster\Entity\Protokoll;
use WSC\SuluSchaufenster\Entity\ProtokollAktion;

/**
 * The review of member pages (issue #38): the admin sees the members whose draft differs from the live page,
 * publishes it or sends it back with a reason. The member gets a mail, the decision is logged.
 *
 * A rejected draft stays as it is (the member's work is not thrown away). It is marked "Abgelehnt" in the list
 * until the member saves it again.
 */
class PageReview
{
    public const PUBLISH = 'veroeffentlichen';

    public const REJECT = 'ablehnen';

    private const OPEN = 'Zu prüfen';

    private const REJECTED = 'Abgelehnt, wartet auf Änderung';

    private const NONE = 'Kein offener Entwurf';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReviewPending $pending,
        private readonly MessageBusInterface $messageBus,
        private readonly MailerInterface $mailer,
        private readonly MemberInvitation $invitation,
        private readonly MemberUsers $users,
        private readonly UrlGeneratorInterface $router,
        private readonly Environment $twig,
        private readonly LoggerInterface $logger,
        private readonly string $webspaceKey,
        private readonly string $locale,
    ) {
    }

    /**
     * Members with an open draft, newest change first, the ones sent back after the open ones.
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function list(int $page, int $limit): array
    {
        $limit = \max(1, \min(100, $limit));

        /** @var list<Mitglied> $members */
        $members = $this->entityManager->createQueryBuilder()
            ->select('m')
            ->from(Mitglied::class, 'm')
            ->where('m.reviewRequired = true')
            ->andWhere('m.status = :active')
            ->setParameter('active', MitgliedStatus::Aktiv)
            ->getQuery()
            ->getResult();

        $byId = [];
        foreach ($members as $member) {
            $byId[(int) $member->getId()] = $member;
        }
        $changes = $this->pending->changes(\array_keys($byId));

        $rows = [];
        foreach ($changes as $id => $changed) {
            $member = $byId[$id];
            $status = $this->statusOf($member, $changed);
            $rows[] = [
                'id' => $id,
                'organisation' => $member->getAccount()->getName(),
                'statusLabel' => $status,
                'updated' => $changed->format(\DATE_ATOM),
                'sort' => (self::OPEN === $status ? '0' : '1') . $changed->format('YmdHis'),
            ];
        }
        \usort($rows, static fn (array $a, array $b): int => ($a['sort'][0] <=> $b['sort'][0]) ?: \strcmp($b['sort'], $a['sort']));
        $rows = \array_map(static function (array $row): array {
            unset($row['sort']);

            return $row;
        }, $rows);

        return ['items' => \array_slice($rows, (\max(1, $page) - 1) * $limit, $limit), 'total' => \count($rows)];
    }

    /**
     * A member who needs a review and is active (an open draft is not required: the answer to a decision
     * is still shown after the draft is published).
     */
    public function find(int $id): ?Mitglied
    {
        $member = $this->entityManager->find(Mitglied::class, $id);

        return $member instanceof Mitglied && $member->isReviewRequired() && null !== $member->getPageUuid() ? $member : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Mitglied $member): array
    {
        $changed = $this->pending->changes([(int) $member->getId()])[(int) $member->getId()] ?? null;

        return [
            'id' => $member->getId(),
            'organisation' => $member->getAccount()->getName(),
            'statusLabel' => null === $changed ? self::NONE : $this->statusOf($member, $changed),
            'updated' => $changed?->format(\DATE_ATOM),
            'pageLink' => $this->router->generate('sulu_admin', [], UrlGeneratorInterface::ABSOLUTE_URL)
                . '#/webspaces/' . $this->webspaceKey . '/pages/' . $this->locale . '/' . $member->getPageUuid(),
            'decision' => null,
            'reason' => '',
        ];
    }

    /**
     * @param string $decision one of PUBLISH, REJECT
     *
     * @throws \InvalidArgumentException a message for the admin
     */
    public function decide(Mitglied $member, string $decision, string $reason, int $userId, string $userName): Protokoll
    {
        $uuid = $member->getPageUuid();
        $reason = \trim($reason);
        if (null === $uuid || !\in_array((int) $member->getId(), $this->pending->among([(int) $member->getId()]), true)) {
            throw new \InvalidArgumentException('Es gibt keinen offenen Entwurf zu diesem Mitglied.');
        }

        switch ($decision) {
            case self::PUBLISH:
                $this->messageBus->dispatch(new Envelope(
                    new ApplyWorkflowTransitionPageMessage(['uuid' => $uuid], $this->locale, 'publish'),
                    [new EnableFlushStamp()],
                ));
                $action = ProtokollAktion::Freigegeben;
                break;
            case self::REJECT:
                if ('' === $reason) {
                    throw new \InvalidArgumentException('Bitte einen Grund für die Ablehnung angeben.');
                }
                $action = ProtokollAktion::Abgelehnt;
                break;
            default:
                throw new \InvalidArgumentException('Bitte eine Entscheidung wählen.');
        }

        $entry = new Protokoll($member, Protokoll::TYPE_PAGE, (int) $member->getId(), 'Seite', $action, $userId, $userName, '' === $reason ? null : $reason);
        $this->entityManager->wrapInTransaction(function () use ($entry): void {
            $this->entityManager->persist($entry);
            $this->entityManager->flush();
        });

        try {
            $this->tellMember($member, $action, '' === $reason ? null : $reason);
        } catch (\Throwable $e) {
            $this->logger->error('Mail about the page decision failed: ' . $e->getMessage(), ['member' => $member->getId()]);
        }

        return $entry;
    }

    private function statusOf(Mitglied $member, \DateTimeImmutable $changed): string
    {
        $last = $this->entityManager->getRepository(Protokoll::class)->findOneBy(
            ['mitglied' => $member, 'objectType' => Protokoll::TYPE_PAGE],
            ['createdAt' => 'DESC', 'id' => 'DESC'],
        );

        return $last instanceof Protokoll && ProtokollAktion::Abgelehnt === $last->getAction() && $last->getCreatedAt() >= $changed
            ? self::REJECTED
            : self::OPEN;
    }

    private function tellMember(Mitglied $member, ProtokollAktion $action, ?string $reason): void
    {
        $sender = $this->invitation->senderAddress();
        $recipients = [];
        foreach ($this->users->of($member) as $user) {
            $email = (string) $user->getEmail();
            if (false !== \filter_var($email, \FILTER_VALIDATE_EMAIL)) {
                $recipients[] = $email;
            }
        }
        if ('' === $sender || [] === $recipients) {
            return;
        }

        $name = $member->getAccount()->getName();
        $this->mailer->send(
            (new Email())
                ->from($sender)
                ->to(...\array_values(\array_unique($recipients)))
                ->subject(ProtokollAktion::Freigegeben === $action ? 'Ihre Seite ist veröffentlicht' : 'Ihre Seite wurde nicht veröffentlicht')
                ->text($this->twig->render('@WSCSuluSchaufenster/mail/page_result.txt.twig', [
                    'organisation' => $name,
                    'action' => $action->value,
                    'reason' => $reason,
                    'link' => $this->router->generate('sulu_admin', [], UrlGeneratorInterface::ABSOLUTE_URL)
                        . '#/meine-seite/' . $this->webspaceKey . '/' . $this->locale . '/' . $member->getPageUuid(),
                ])),
        );
    }
}
