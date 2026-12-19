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

use Psr\Log\LoggerInterface;

/**
 * Die Jobs, die sonst per Cron-Befehl laufen (Issue #86), für Hostings, deren Cronjobs nur eine URL aufrufen
 * (All-Inkl). Ein Aufruf alle 15 Minuten reicht: Jeder Job meldet nur einmal oder drosselt sich selbst, ein
 * häufiger Aufruf schadet nicht.
 *
 * - Slides, die abgelaufen sind: Mail an das Mitglied (einmal je Slide)
 * - Sammel-Mail "Zu prüfen" (nur nach der Wartezeit seit der letzten Mail)
 * - Monitore, die ausgefallen sind: Mail an die Admins (einmal je Ausfall)
 * - Formular-Einträge nach der Löschfrist löschen (nur wenn eine Löschfrist eingestellt ist)
 *
 * Ein Fehler in einem Job stoppt die anderen nicht.
 */
class CronJobs
{
    public const SLIDE_EXPIRY = 'slides-ablauf';
    public const REVIEW_SUMMARY = 'pruefungen';
    public const MONITOR_OUTAGE = 'monitore-ausfall';
    public const ENTRY_RETENTION = 'anfragen-aufraeumen';

    public function __construct(
        private readonly SlideExpiry $expiry,
        private readonly ReviewNotifier $notifier,
        private readonly MonitorOutage $outage,
        private readonly EntryRetention $retention,
        private readonly GeneralSettings $settings,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return list<string> names of the jobs that failed, empty when all went well
     */
    public function run(\DateTimeImmutable $now): array
    {
        $failed = [];
        $jobs = [
            self::SLIDE_EXPIRY => function () use ($now): void {
                $result = $this->expiry->notify($now);
                if ($result['failed'] > 0) {
                    throw new \RuntimeException(\sprintf('%d expiry mail(s) could not be sent', $result['failed']));
                }
            },
            self::REVIEW_SUMMARY => function (): void {
                $this->notifier->sendSummaries();
            },
            self::MONITOR_OUTAGE => function () use ($now): void {
                if ($this->outage->notify($now)['failed']) {
                    throw new \RuntimeException('The outage mail could not be sent');
                }
            },
            self::ENTRY_RETENTION => function () use ($now): void {
                // No retention period set (0): nothing is ever deleted
                $days = $this->settings->entryRetentionDays();
                if ($days >= 1) {
                    $this->retention->purge($days, $now);
                }
            },
        ];

        foreach ($jobs as $name => $job) {
            try {
                $job();
            } catch (\Throwable $exception) {
                $failed[] = $name;
                $this->logger->error('Cron job {job} failed: {message}', ['job' => $name, 'message' => $exception->getMessage(), 'exception' => $exception]);
            }
        }

        return $failed;
    }
}
