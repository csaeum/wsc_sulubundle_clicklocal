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
    public function testNewMemberIsActiveWithDefaultQuotasAndNoReview(): void
    {
        $mitglied = new Mitglied($this->createStub(AccountInterface::class));

        self::assertTrue($mitglied->isActive());
        self::assertFalse($mitglied->isReviewRequired());
        self::assertSame(100, $mitglied->getEffectiveMaxSlides());
        self::assertSame(5, $mitglied->getEffectiveMaxSlidesPerMonitor());
    }

    public function testOwnQuotasOverrideTheDefaults(): void
    {
        $mitglied = (new Mitglied($this->createStub(AccountInterface::class)))
            ->setMaxSlides(10)
            ->setMaxSlidesPerMonitor(0);

        self::assertSame(10, $mitglied->getEffectiveMaxSlides());
        self::assertSame(0, $mitglied->getEffectiveMaxSlidesPerMonitor());
    }

    public function testPausedMemberIsNotActive(): void
    {
        $mitglied = (new Mitglied($this->createStub(AccountInterface::class)))->setStatus(MitgliedStatus::Pausiert);

        self::assertFalse($mitglied->isActive());
    }
}
