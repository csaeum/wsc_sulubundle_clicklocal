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

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Sulu\Bundle\ContactBundle\Entity\Account;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Sulu\Page\Application\Message\ApplyWorkflowTransitionPageMessage;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;
use WSC\SuluClickLocal\Entity\Mitglied;
use WSC\SuluClickLocal\Entity\Protokoll;
use WSC\SuluClickLocal\Entity\ProtokollAktion;
use WSC\SuluClickLocal\Mail\MailFactory;
use WSC\SuluClickLocal\Service\MemberInvitation;
use WSC\SuluClickLocal\Service\MemberUsers;
use WSC\SuluClickLocal\Service\PageReview;
use WSC\SuluClickLocal\Service\ReviewPending;

final class PageReviewTest extends TestCase
{
    /** @var list<object> */
    private array $persisted = [];

    public function testPublishingSendsThePublishTransitionAndIsLogged(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')->willReturnCallback(static function (object $envelope): Envelope {
            self::assertInstanceOf(Envelope::class, $envelope);
            $message = $envelope->getMessage();
            self::assertInstanceOf(ApplyWorkflowTransitionPageMessage::class, $message);
            self::assertSame('publish', $message->getTransitionName());
            self::assertSame('de', $message->getLocale());

            return $envelope;
        });

        $entry = $this->review(bus: $bus)->decide($this->member(), PageReview::PUBLISH, '', 3, 'Admin Anna');

        self::assertSame(ProtokollAktion::Freigegeben, $entry->getAction());
        self::assertSame(Protokoll::TYPE_PAGE, $entry->getObjectType());
        self::assertSame('Admin Anna', $entry->getUserName());
        self::assertSame([$entry], $this->persisted);
    }

    public function testRejectingNeedsAReasonAndPublishesNothing(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::never())->method('dispatch');
        $review = $this->review(bus: $bus);

        try {
            $review->decide($this->member(), PageReview::REJECT, '  ', 3, 'Admin Anna');
            self::fail('a reason is required');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('Grund', $e->getMessage());
        }
        self::assertSame([], $this->persisted, 'nothing is logged for a refused decision');

        $entry = $review->decide($this->member(), PageReview::REJECT, 'Bilder fehlen', 3, 'Admin Anna');
        self::assertSame(ProtokollAktion::Abgelehnt, $entry->getAction());
        self::assertSame('Bilder fehlen', $entry->getReason());
    }

    public function testWithoutAnOpenDraftThereIsNothingToDecide(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->review(open: false)->decide($this->member(), PageReview::PUBLISH, '', 3, 'Admin Anna');
    }

    public function testUnknownDecisionIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->review()->decide($this->member(), 'sperren', 'x', 3, 'Admin Anna');
    }

    public function testTheMemberGetsTheResultWithTheReason(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->willReturnCallback(static function (Email $mail): void {
            self::assertSame('kontakt@example.org', $mail->getTo()[0]->getAddress());
            self::assertStringContainsString('nicht veröffentlicht', (string) $mail->getSubject());
        });

        $this->review(mailer: $mailer)->decide($this->member(), PageReview::REJECT, 'Bilder fehlen', 3, 'Admin Anna');
    }

    public function testAMailThatFailsIsLoggedAndTheDecisionStands(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new \RuntimeException('smtp down'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        $entry = $this->review(mailer: $mailer, logger: $logger)->decide($this->member(), PageReview::PUBLISH, '', 3, 'Admin Anna');

        self::assertSame([$entry], $this->persisted);
    }

    public function testADraftSentBackIsMarkedUntilTheMemberSavesAgain(): void
    {
        $member = $this->member();
        $sentBack = new Protokoll($member, Protokoll::TYPE_PAGE, 5, 'Seite', ProtokollAktion::Abgelehnt, 3, 'Admin Anna', 'x');

        $review = $this->review(last: $sentBack, changed: new \DateTimeImmutable('-1 day'));
        self::assertSame('Abgelehnt, wartet auf Änderung', $review->detail($member)['statusLabel']);

        $review = $this->review(last: $sentBack, changed: new \DateTimeImmutable('+1 hour'));
        self::assertSame('Zu prüfen', $review->detail($member)['statusLabel'], 'saved again after the rejection');

        $review = $this->review(open: false);
        self::assertSame('Kein offener Entwurf', $review->detail($member)['statusLabel']);
    }

    public function testOnlyMembersWithReviewDutyAndAPageCanBeReviewed(): void
    {
        $member = $this->member();
        $review = $this->review(members: [5 => $member]);
        self::assertNull($review->find(5), 'review is off for this member');

        $member->setReviewRequired(true);
        self::assertSame($member, $review->find(5));
        self::assertNull($review->find(6));
    }

    private function member(): Mitglied
    {
        $account = new Account();
        $account->setName('Blumen Rosa');

        return (new Mitglied($account))->setPageUuid('uuid-1');
    }

    /**
     * @param array<int, Mitglied> $members
     */
    private function review(
        ?MessageBusInterface $bus = null,
        ?MailerInterface $mailer = null,
        ?LoggerInterface $logger = null,
        bool $open = true,
        ?Protokoll $last = null,
        ?\DateTimeImmutable $changed = null,
        array $members = [],
    ): PageReview {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findOneBy')->willReturn($last);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(function (object $entity): void {
            $this->persisted[] = $entity;
        });
        $entityManager->method('wrapInTransaction')->willReturnCallback(static fn (callable $callback): mixed => $callback());
        $entityManager->method('find')->willReturnCallback(static fn (string $class, mixed $id): ?object => $members[$id] ?? null);
        $entityManager->method('getRepository')->willReturn($repository);

        // The member in these tests has no id, so the pending query is asked for id 0
        $pending = $this->createStub(ReviewPending::class);
        $pending->method('changes')->willReturn($open ? [0 => $changed ?? new \DateTimeImmutable()] : []);
        $pending->method('among')->willReturn($open ? [0] : []);

        $invitation = $this->createStub(MemberInvitation::class);
        $invitation->method('senderAddress')->willReturn('info@example.org');
        $users = $this->createStub(MemberUsers::class);
        $user = new User();
        $user->setEmail('kontakt@example.org');
        $users->method('of')->willReturn([$user]);
        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn('https://example.org/admin');
        $twig = $this->createStub(Environment::class);
        $twig->method('render')->willReturn('Text');
        $defaultBus = $this->createStub(MessageBusInterface::class);
        $defaultBus->method('dispatch')->willReturnCallback(static fn (object $message): Envelope => $message instanceof Envelope ? $message : new Envelope($message));

        return new PageReview(
            $entityManager,
            $pending,
            $bus ?? $defaultBus,
            $mailer ?? $this->createStub(MailerInterface::class),
            $invitation,
            $users,
            $router,
            new MailFactory($twig),
            $logger ?? $this->createStub(LoggerInterface::class),
            'website',
            'de',
        );
    }
}
