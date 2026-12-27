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
use Sulu\Bundle\MediaBundle\Media\Manager\MediaManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use WSC\SuluClickLocal\Entity\Einstellungen;
use WSC\SuluClickLocal\Service\AdminMailSettings;
use WSC\SuluClickLocal\Service\GeneralSettings;
use WSC\SuluClickLocal\Service\SlideMediaReader;

final class AdminMailSettingsTest extends TestCase
{
    public function testTextsAndBrandComeFromTheSettings(): void
    {
        $settings = $this->settings((new Einstellungen())->applyMail(['review' => ['subject' => 'X']], 'Verein', null, '#0a7d3b', 'https://example.org'));

        self::assertSame(['review' => ['subject' => 'X']], $settings->texts());
        self::assertSame('Verein', $settings->brandName());
        self::assertSame('#0a7d3b', $settings->color());
        self::assertSame('https://example.org', $settings->websiteUrl());
        self::assertSame('', $settings->logoUrl());
    }

    public function testNothingSetGivesEmptyValues(): void
    {
        $settings = $this->settings(null);

        self::assertSame([], $settings->texts());
        self::assertSame('', $settings->brandName());
        self::assertSame('', $settings->color());
        self::assertSame('', $settings->websiteUrl());
        self::assertSame('', $settings->logoUrl());
    }

    public function testLogoBecomesAFullAddressOfTheScaledCopy(): void
    {
        $settings = $this->settings((new Einstellungen())->applyMail([], null, 7, null, null), 'image/png', ['wsc_mail_logo.png' => '/uploads/media/wsc_mail_logo/01/7-logo.png?v=1-0']);

        self::assertSame('https://verein.example.org/uploads/media/wsc_mail_logo/01/7-logo.png?v=1-0', $settings->logoUrl());
    }

    public function testLogoFallsBackToTheJpgCopy(): void
    {
        $settings = $this->settings((new Einstellungen())->applyMail([], null, 7, null, null), 'image/jpeg', ['wsc_mail_logo.jpg' => '/uploads/media/wsc_mail_logo/01/7-logo.jpg']);

        self::assertSame('https://verein.example.org/uploads/media/wsc_mail_logo/01/7-logo.jpg', $settings->logoUrl());
    }

    public function testNoPictureNoLogo(): void
    {
        $settings = $this->settings((new Einstellungen())->applyMail([], null, 7, null, null), 'application/pdf', ['wsc_mail_logo.png' => '/x.png']);

        self::assertSame('', $settings->logoUrl());
    }

    public function testMissingMediaOrErrorMeansNoLogo(): void
    {
        $row = (new Einstellungen())->applyMail([], null, 7, null, null);

        self::assertSame('', $this->settings($row, null, [])->logoUrl());

        $reader = $this->createStub(SlideMediaReader::class);
        $reader->method('describe')->willThrowException(new \RuntimeException('db down'));
        self::assertSame('', $this->settings($row, 'image/png', [], $reader)->logoUrl());
    }

    /**
     * @param array<string, string> $urls the scaled copies of the media the manager returns
     */
    private function settings(?Einstellungen $row, ?string $mime = null, array $urls = [], ?SlideMediaReader $reader = null): AdminMailSettings
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willReturn($row);

        if (null === $reader) {
            $reader = $this->createStub(SlideMediaReader::class);
            $reader->method('describe')->willReturn(null === $mime ? null : ['collection' => 1, 'mime' => $mime, 'bytes' => 10, 'width' => 100, 'height' => 50]);
        }
        $mediaManager = $this->createStub(MediaManagerInterface::class);
        $mediaManager->method('getFormatUrls')->willReturn([7 => $urls]);
        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn('https://verein.example.org/admin/');

        return new AdminMailSettings(new GeneralSettings($entityManager, 0, 3), $mediaManager, $reader, $router, 'de');
    }
}
