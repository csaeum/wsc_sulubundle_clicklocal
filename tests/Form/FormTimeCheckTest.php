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

namespace WSC\SuluSchaufenster\Tests\Form;

use PHPUnit\Framework\TestCase;
use WSC\SuluSchaufenster\Form\FormTimeCheck;
use WSC\SuluSchaufenster\Service\GeneralSettings;

final class FormTimeCheckTest extends TestCase
{
    public function testAcceptsAStampThatIsOldEnough(): void
    {
        $check = new FormTimeCheck('secret', $this->settings(3));

        self::assertTrue($check->isAcceptable($check->token(1000), 1003));
        self::assertTrue($check->isAcceptable($check->token(1000), 900000));
    }

    public function testRefusesTooFastMissingForgedAndFutureStamps(): void
    {
        $check = new FormTimeCheck('secret', $this->settings(3));

        self::assertFalse($check->isAcceptable($check->token(1000), 1002), 'too fast');
        self::assertFalse($check->isAcceptable(null, 2000), 'missing');
        self::assertFalse($check->isAcceptable('', 2000));
        self::assertFalse($check->isAcceptable(['1000.x'], 2000));
        self::assertFalse($check->isAcceptable('1000.' . \str_repeat('a', 64), 2000), 'forged signature');
        self::assertFalse($check->isAcceptable('1.' . \explode('.', $check->token(1000))[1], 2000), 'stamp changed, signature of another');
        self::assertFalse((new FormTimeCheck('other', $this->settings(3)))->isAcceptable($check->token(1000), 2000), 'other secret');
        self::assertFalse($check->isAcceptable($check->token(5000), 2000), 'from the future');
    }

    public function testSwitchedOffAcceptsEverything(): void
    {
        $check = new FormTimeCheck('secret', $this->settings(0));

        self::assertFalse($check->isEnabled());
        self::assertTrue($check->isAcceptable(null, 1));
    }

    private function settings(int $minSeconds): GeneralSettings
    {
        $settings = $this->createStub(GeneralSettings::class);
        $settings->method('formMinSeconds')->willReturn($minSeconds);

        return $settings;
    }
}
