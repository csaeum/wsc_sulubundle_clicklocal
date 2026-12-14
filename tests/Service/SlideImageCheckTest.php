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

namespace WSC\SuluSchaufenster\Tests\Service;

use PHPUnit\Framework\TestCase;
use WSC\SuluSchaufenster\Entity\Ausrichtung;
use WSC\SuluSchaufenster\Entity\Monitor;
use WSC\SuluSchaufenster\Service\SlideImageCheck;

final class SlideImageCheckTest extends TestCase
{
    public function testGoodPictureHasNoProblems(): void
    {
        self::assertSame([], (new SlideImageCheck(5))->check('image/jpeg', 2_000_000, 1920, 1080, [$this->monitor('Rathaus', 1920, 1080)]));
    }

    public function testFormatSizeAndResolutionAreReported(): void
    {
        $problems = (new SlideImageCheck(5))->check('image/gif', 6 * 1048576, 800, 400, [$this->monitor('Rathaus', 1920, 1080)]);

        self::assertCount(3, $problems);
        self::assertStringContainsString('JPEG, PNG, WebP', $problems[0]);
        self::assertStringContainsString('höchstens 5 MB', $problems[1]);
        self::assertStringContainsString('Mindestens 960 × 540, besser 1920 × 1080', $problems[2]);
    }

    public function testHalfOfTheScreenIsEnoughAndEveryMonitorIsChecked(): void
    {
        $check = new SlideImageCheck(5);
        $wide = $this->monitor('Quer', 1920, 1080);
        $tall = $this->monitor('Hoch', 1080, 1920, Ausrichtung::Hoch);

        self::assertSame([], $check->check('image/png', 1000, 960, 540, [$wide]));

        $problems = $check->check('image/png', 1000, 960, 540, [$wide, $tall]);
        self::assertCount(1, $problems);
        self::assertStringContainsString('„Hoch“', $problems[0]);
    }

    public function testZeroMeansNoSizeLimit(): void
    {
        self::assertSame([], (new SlideImageCheck(0))->check('image/webp', 900 * 1048576, 1920, 1080, []));
    }

    private function monitor(string $name, int $width, int $height, Ausrichtung $orientation = Ausrichtung::Quer): Monitor
    {
        return (new Monitor())->apply($name, \strtolower($name), 5, $orientation, $width, $height, null, true);
    }
}
