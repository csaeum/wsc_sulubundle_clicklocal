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

/**
 * A part of the data of a member that goes away when the member is deleted (contact form, slides, ...).
 * Features that store data per member implement this; the teardown asks every implementation what it would
 * remove (for the confirmation) and then lets it remove it. Services are tagged automatically.
 */
interface MemberDataRemoverInterface
{
    /**
     * What {@see remove()} would delete, one entry per kind of data.
     *
     * @return list<string> short descriptions for the confirmation dialog, e.g. "12 Slides"
     */
    public function describe(Mitglied $mitglied): array;

    /**
     * Deletes the data for good: records, files and everything derived from them (thumbnails, trash, logs).
     * Must not fail when there is nothing left (a failed deletion is run again).
     */
    public function remove(Mitglied $mitglied): void;
}
