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

use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Entity\Monitor;
use WSC\SuluSchaufenster\Entity\Slide;

/**
 * Enforces the quotas on the server: X (slides a member may upload in total) and Y (slides of a member that
 * run on one monitor at the same time). The limits come from GeneralSettings (member, monitor, general, default).
 * Slides of the community have neither quota.
 */
class SlideQuota
{
    public function __construct(
        private readonly GeneralSettings $settings,
        private readonly SlideCounter $counter,
    ) {
    }

    /**
     * Call before a new slide (a new upload) is saved.
     *
     * @throws QuotaExceededException
     */
    public function assertCanUpload(Mitglied $mitglied): void
    {
        $max = $this->settings->maxSlides($mitglied);
        if ($this->counter->uploads($mitglied) >= $max) {
            throw new QuotaExceededException(0 === $max
                ? 'Für Sie sind keine Slides freigeschaltet. Bitte wenden Sie sich an die Verwaltung.'
                : \sprintf('Sie haben schon %d von %d erlaubten Slides hochgeladen. Löschen Sie eine Slide, die Sie nicht mehr brauchen, oder bitten Sie die Verwaltung um mehr Platz.', $max, $max));
        }
    }

    /**
     * Call before a slide is put on a monitor, or before a slide that sits on monitors is switched on or handed in.
     * The slide itself does not count against itself.
     *
     * @throws QuotaExceededException
     */
    public function assertCanShow(Slide $slide, Monitor $monitor): void
    {
        $mitglied = $slide->getMitglied();
        if (null === $mitglied) {
            return;
        }

        $max = $this->settings->maxSlidesPerMonitor($mitglied, $monitor);
        if ($this->counter->onMonitor($mitglied, $monitor, $slide->getId()) >= $max) {
            throw new QuotaExceededException(0 === $max
                ? \sprintf('Auf dem Monitor „%s“ dürfen Sie keine Slides zeigen.', $monitor->getName())
                : \sprintf('Auf dem Monitor „%s“ laufen schon %d von %d erlaubten Slides von Ihnen. Nehmen Sie dort eine Slide heraus oder wählen Sie einen anderen Monitor.', $monitor->getName(), $max, $max));
        }
    }

    /**
     * How many more uploads the member may do (for the member's screen).
     */
    public function remainingUploads(Mitglied $mitglied): int
    {
        return \max(0, $this->settings->maxSlides($mitglied) - $this->counter->uploads($mitglied));
    }

    /**
     * How many more slides the member may show on this monitor (for the member's screen).
     */
    public function remainingOnMonitor(Mitglied $mitglied, Monitor $monitor): int
    {
        return \max(0, $this->settings->maxSlidesPerMonitor($mitglied, $monitor) - $this->counter->onMonitor($mitglied, $monitor));
    }
}
