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
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;
use WSC\SuluClickLocal\Entity\Ausrichtung;
use WSC\SuluClickLocal\Entity\Monitor;
use WSC\SuluClickLocal\Mail\MailFactory;
use WSC\SuluClickLocal\Service\MemberInvitation;
use WSC\SuluClickLocal\Service\MonitorOutage;
use WSC\SuluClickLocal\Service\MonitorStatus;
use WSC\SuluClickLocal\Service\ReviewNotifier;

final class MonitorOutageTest extends TestCase
{
    private const NOW = '2026-12-15 12:00:00';

    public function testOnlyOfflineMonitorsAreDue(): void
    {
        $offline = $this->monitor('Rathaus', '2026-12-15 10:00:00');
        $online = $this->monitor('Bäckerei', '2026-12-15 11:50:00');
        $grace = $this->monitor('Apotheke', '2026-12-15 11:30:00');

        $due = $this->outage([$offline, $online, $grace], $this->createStub(MailerInterface::class))->due(new \DateTimeImmutable(self::NOW));

        self::assertSame([$offline], $due);
    }

    public function testOneMailNamesAllOfflineMonitorsAndMarksThem(): void
    {
        $a = $this->monitor('Rathaus', '2026-12-15 10:00:00');
        $b = $this->monitor('ClickLocal', '2026-12-14 09:00:00');
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->willReturnCallback(static function (Email $mail): void {
            self::assertSame('admin@example.org', $mail->getTo()[0]->getAddress());
            self::assertSame('Monitore offline: 2 Monitore', $mail->getSubject());
        });
        $now = new \DateTimeImmutable(self::NOW);

        $result = $this->outage([$a, $b], $mailer)->notify($now);

        self::assertSame(['monitors' => 2, 'failed' => false], $result);
        self::assertSame($now, $a->getOutageNotifiedAt());
        self::assertSame($now, $b->getOutageNotifiedAt());
    }

    public function testASingleMonitorGetsItsNameInTheSubject(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->willReturnCallback(static function (Email $mail): void {
            self::assertSame('Monitor offline: Rathaus', $mail->getSubject());
        });

        $this->outage([$this->monitor('Rathaus', '2026-12-15 10:00:00')], $mailer)->notify(new \DateTimeImmutable(self::NOW));
    }

    public function testNothingDueMeansNoMail(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');

        $result = $this->outage([$this->monitor('Rathaus', '2026-12-15 11:55:00')], $mailer)->notify(new \DateTimeImmutable(self::NOW));

        self::assertSame(['monitors' => 0, 'failed' => false], $result);
    }

    public function testAFailedMailLeavesTheMonitorsUnmarkedForTheNextRun(): void
    {
        $monitor = $this->monitor('Rathaus', '2026-12-15 10:00:00');
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new \RuntimeException('smtp down'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        $result = $this->outage([$monitor], $mailer, logger: $logger)->notify(new \DateTimeImmutable(self::NOW));

        self::assertSame(['monitors' => 0, 'failed' => true], $result);
        self::assertNull($monitor->getOutageNotifiedAt());
    }

    public function testWithoutSenderOrRecipientNothingIsSentOrMarked(): void
    {
        foreach ([['sender' => '', 'to' => ['admin@example.org']], ['sender' => 'info@example.org', 'to' => []]] as $case) {
            $monitor = $this->monitor('Rathaus', '2026-12-15 10:00:00');
            $mailer = $this->createMock(MailerInterface::class);
            $mailer->expects(self::never())->method('send');

            $result = $this->outage([$monitor], $mailer, $case['sender'], $case['to'])->notify(new \DateTimeImmutable(self::NOW));

            self::assertSame(['monitors' => 0, 'failed' => false], $result);
            self::assertNull($monitor->getOutageNotifiedAt());
        }
    }

    private function monitor(string $name, string $lastSeen): Monitor
    {
        $monitor = new Monitor();
        $monitor->apply($name, \strtolower($name), 5, Ausrichtung::Quer, 1920, 1080, null, true);

        return $monitor->seen(new \DateTimeImmutable($lastSeen));
    }

    /**
     * @param list<Monitor> $rows what the query returns
     * @param list<string>  $to
     */
    private function outage(array $rows, MailerInterface $mailer, string $sender = 'info@example.org', array $to = ['admin@example.org'], ?LoggerInterface $logger = null): MonitorOutage
    {
        $query = $this->createStub(Query::class);
        $query->method('getResult')->willReturn($rows);
        $builder = $this->createStub(QueryBuilder::class);
        foreach (['select', 'from', 'where', 'andWhere', 'orderBy'] as $method) {
            $builder->method($method)->willReturnSelf();
        }
        $builder->method('getQuery')->willReturn($query);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('createQueryBuilder')->willReturn($builder);

        $invitation = $this->createStub(MemberInvitation::class);
        $invitation->method('senderAddress')->willReturn($sender);
        $recipients = $this->createStub(ReviewNotifier::class);
        $recipients->method('adminAddresses')->willReturn($to);
        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn('https://example.org/admin');
        $twig = $this->createStub(Environment::class);
        $twig->method('render')->willReturn('Text');

        return new MonitorOutage($entityManager, $mailer, $invitation, $recipients, new MonitorStatus(), $router, new MailFactory($twig), $logger ?? $this->createStub(LoggerInterface::class));
    }
}
