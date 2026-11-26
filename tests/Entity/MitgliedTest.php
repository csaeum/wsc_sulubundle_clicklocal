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

namespace WSC\SuluSchaufenster\Tests\Entity;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ContactBundle\Entity\AccountInterface;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Entity\MitgliedStatus;

final class MitgliedTest extends TestCase
{
    public function testNewMemberIsActiveWithoutOwnQuotasAndNoReview(): void
    {
        $mitglied = new Mitglied($this->createStub(AccountInterface::class));

        self::assertTrue($mitglied->isActive());
        self::assertFalse($mitglied->isReviewRequired());
        self::assertNull($mitglied->getMaxSlides());
        self::assertNull($mitglied->getMaxSlidesPerMonitor());
    }

    public function testPausedMemberIsNotActive(): void
    {
        $mitglied = (new Mitglied($this->createStub(AccountInterface::class)))->setStatus(MitgliedStatus::Pausiert);

        self::assertFalse($mitglied->isActive());
    }
}
