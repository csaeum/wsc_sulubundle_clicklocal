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
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Sulu\Bundle\ContactBundle\Entity\Account;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;
use WSC\SuluClickLocal\Entity\Mitglied;
use WSC\SuluClickLocal\Entity\ProtokollAktion;
use WSC\SuluClickLocal\Entity\Slide;
use WSC\SuluClickLocal\Entity\SlideStatus;
use WSC\SuluClickLocal\Mail\MailFactory;
use WSC\SuluClickLocal\Service\MemberInvitation;
use WSC\SuluClickLocal\Service\MemberUsers;
use WSC\SuluClickLocal\Service\SlideReview;

final class SlideReviewTest extends TestCase
{
    /** @var list<object> */
    private array $persisted = [];

    public function testApprovingASlideInReviewRunsItAndIsLogged(): void
    {
        $slide = $this->slide(SlideStatus::ZurPruefung);

        $entry = $this->review()->decide($slide, SlideReview::APPROVE, '', 3, 'Admin Anna');

        self::assertSame(SlideStatus::Freigegeben, $slide->getStatus());
        self::assertSame(ProtokollAktion::Freigegeben, $entry->getAction());
        self::assertSame('Admin Anna', $entry->getUserName());
        self::assertSame('Sommerfest', $entry->getObjectTitle());
        self::assertSame([$entry], $this->persisted);
    }

    public function testRejectingNeedsAReasonAndKeepsTheSlideOff(): void
    {
        $slide = $this->slide(SlideStatus::ZurPruefung);

        try {
            $this->review()->decide($slide, SlideReview::REJECT, '  ', 3, 'Admin Anna');
            self::fail('a reason is required');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('Grund', $e->getMessage());
        }
        self::assertSame(SlideStatus::ZurPruefung, $slide->getStatus());
        self::assertSame([], $this->persisted, 'nothing is logged for a refused decision');

        $entry = $this->review()->decide($slide, SlideReview::REJECT, 'Bild unscharf', 3, 'Admin Anna');
        self::assertSame(SlideStatus::Abgelehnt, $slide->getStatus());
        self::assertSame('Bild unscharf', $slide->getRejectionReason());
        self::assertSame(ProtokollAktion::Abgelehnt, $entry->getAction());
    }

    public function testBlockingARunningSlideIsLoggedAsBlock(): void
    {
        $slide = $this->slide(SlideStatus::Freigegeben);

        $entry = $this->review()->decide($slide, SlideReview::BLOCK, 'Rechtsverstoß', 3, 'Admin Anna');

        self::assertSame(SlideStatus::Abgelehnt, $slide->getStatus());
        self::assertSame(ProtokollAktion::Gesperrt, $entry->getAction());
    }

    public function testRejectingARunningSlideIsNotAllowed(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->review()->decide($this->slide(SlideStatus::Freigegeben), SlideReview::REJECT, 'x', 3, 'Admin Anna');
    }

    public function testBlockedSlideCanBeApprovedAgain(): void
    {
        $slide = $this->slide(SlideStatus::Abgelehnt);

        $this->review()->decide($slide, SlideReview::APPROVE, '', 3, 'Admin Anna');

        self::assertSame(SlideStatus::Freigegeben, $slide->getStatus());
    }

    public function testDraftCannotBeApproved(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->review()->decide($this->slide(SlideStatus::Entwurf), SlideReview::APPROVE, '', 3, 'Admin Anna');
    }

    public function testCommunitySlideIsNeverReviewed(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Gemeinschaft');
        $this->review()->decide(new Slide(null, 7), SlideReview::APPROVE, '', 3, 'Admin Anna');
    }

    public function testUnknownDecisionIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->review()->decide($this->slide(SlideStatus::ZurPruefung), 'loeschen', '', 3, 'Admin Anna');
    }

    public function testMemberGetsAMailWithTheReason(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->willReturnCallback(static function (Email $mail): void {
            self::assertSame('mitglied@example.org', $mail->getTo()[0]->getAddress());
            self::assertStringContainsString('abgelehnt', (string) $mail->getSubject());
        });

        $this->review(mailer: $mailer, memberMail: 'mitglied@example.org')->decide($this->slide(SlideStatus::ZurPruefung), SlideReview::REJECT, 'Bild unscharf', 3, 'Admin Anna');
    }

    public function testFailingMailDoesNotUndoTheDecision(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new \RuntimeException('smtp down'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');
        $slide = $this->slide(SlideStatus::ZurPruefung);

        $this->review(mailer: $mailer, memberMail: 'mitglied@example.org', logger: $logger)->decide($slide, SlideReview::APPROVE, '', 3, 'Admin Anna');

        self::assertSame(SlideStatus::Freigegeben, $slide->getStatus());
    }

    public function testDraftsAndCommunitySlidesAreNotFound(): void
    {
        $draft = $this->slide(SlideStatus::Entwurf);
        $community = new Slide(null, 7);
        $pending = $this->slide(SlideStatus::ZurPruefung);
        $review = $this->review(slides: [1 => $draft, 2 => $community, 3 => $pending]);

        self::assertNull($review->find(1));
        self::assertNull($review->find(2));
        self::assertSame($pending, $review->find(3));
    }

    private function slide(SlideStatus $status): Slide
    {
        $account = new Account();
        $account->setName('Blumen Rosa');
        $slide = new Slide(new Mitglied($account), 7);
        $slide->apply('Sommerfest', 7, true, null, null, true, false, false);
        match ($status) {
            SlideStatus::Entwurf => null,
            SlideStatus::ZurPruefung => $slide->submit(),
            SlideStatus::Freigegeben => $slide->submit()->approve(null, new \DateTimeImmutable()),
            SlideStatus::Abgelehnt => $slide->submit()->reject('früher', 1, new \DateTimeImmutable()),
        };

        return $slide;
    }

    /**
     * @param array<int, Slide> $slides
     */
    private function review(?MailerInterface $mailer = null, string $memberMail = '', ?LoggerInterface $logger = null, array $slides = []): SlideReview
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(function (object $entity): void {
            $this->persisted[] = $entity;
        });
        $entityManager->method('wrapInTransaction')->willReturnCallback(static fn (callable $callback): mixed => $callback());
        $entityManager->method('find')->willReturnCallback(static fn (string $class, mixed $id): ?object => $slides[$id] ?? null);

        $invitation = $this->createStub(MemberInvitation::class);
        $invitation->method('senderAddress')->willReturn('info@example.org');
        $users = $this->createStub(MemberUsers::class);
        $user = new User();
        $user->setEmail('' === $memberMail ? 'kaputt' : $memberMail);
        $users->method('of')->willReturn([$user]);
        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn('https://example.org/admin');
        $twig = $this->createStub(Environment::class);
        $twig->method('render')->willReturn('Text');

        return new SlideReview($entityManager, $mailer ?? $this->createStub(MailerInterface::class), $invitation, $users, $router, new MailFactory($twig), $logger ?? $this->createStub(LoggerInterface::class));
    }
}
