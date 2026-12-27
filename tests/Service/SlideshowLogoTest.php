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
use WSC\SuluClickLocal\Entity\Einstellungen;
use WSC\SuluClickLocal\Service\GeneralSettings;
use WSC\SuluClickLocal\Service\SlideMediaReader;
use WSC\SuluClickLocal\Service\SlideshowLogo;

final class SlideshowLogoTest extends TestCase
{
    public function testNothingChosenGivesNoLogo(): void
    {
        self::assertSame('', $this->logo(null)->url());
        self::assertSame('', $this->logo((new Einstellungen())->applySiteLogo(null))->url());
    }

    public function testTheScaledPngCopyIsUsedWithARelativeAddress(): void
    {
        $logo = $this->logo((new Einstellungen())->applySiteLogo(7), 'image/png', ['wsc_slideshow_logo.png' => '/uploads/media/wsc_slideshow_logo/01/7-logo.png?v=1-0']);

        self::assertSame('/uploads/media/wsc_slideshow_logo/01/7-logo.png?v=1-0', $logo->url());
    }

    public function testFallsBackToTheJpgCopy(): void
    {
        $logo = $this->logo((new Einstellungen())->applySiteLogo(7), 'image/jpeg', ['wsc_slideshow_logo.jpg' => '/uploads/media/wsc_slideshow_logo/01/7-logo.jpg']);

        self::assertSame('/uploads/media/wsc_slideshow_logo/01/7-logo.jpg', $logo->url());
    }

    public function testNotAPictureOrNoCopyGivesNoLogo(): void
    {
        $row = (new Einstellungen())->applySiteLogo(7);

        self::assertSame('', $this->logo($row, 'application/pdf', ['wsc_slideshow_logo.png' => '/x.png'])->url());
        self::assertSame('', $this->logo($row, 'image/png', [])->url());
        self::assertSame('', $this->logo($row, null, ['wsc_slideshow_logo.png' => '/x.png'])->url());
    }

    public function testOnlyAnAddressOnThisHostIsAccepted(): void
    {
        $row = (new Einstellungen())->applySiteLogo(7);

        self::assertSame('', $this->logo($row, 'image/png', ['wsc_slideshow_logo.png' => 'https://elsewhere.example/logo.png'])->url());
        self::assertSame('', $this->logo($row, 'image/png', ['wsc_slideshow_logo.png' => '//elsewhere.example/logo.png'])->url());
        self::assertSame('', $this->logo($row, 'image/png', ['wsc_slideshow_logo.png' => '/u/"><script>.png'])->url());
    }

    public function testADatabaseErrorMeansNoLogoAndNoFailure(): void
    {
        $reader = $this->createStub(SlideMediaReader::class);
        $reader->method('describe')->willThrowException(new \RuntimeException('db down'));

        self::assertSame('', $this->logo((new Einstellungen())->applySiteLogo(7), 'image/png', [], $reader)->url());
    }

    /**
     * @param array<string, string> $urls the scaled copies of the media the manager returns
     */
    private function logo(?Einstellungen $row, ?string $mime = null, array $urls = [], ?SlideMediaReader $reader = null): SlideshowLogo
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willReturn($row);

        if (null === $reader) {
            $reader = $this->createStub(SlideMediaReader::class);
            $reader->method('describe')->willReturn(null === $mime ? null : ['collection' => 1, 'mime' => $mime, 'bytes' => 10, 'width' => 100, 'height' => 50]);
        }
        $mediaManager = $this->createStub(MediaManagerInterface::class);
        $mediaManager->method('getFormatUrls')->willReturn([7 => $urls]);

        return new SlideshowLogo(new GeneralSettings($entityManager, 0, 3), $mediaManager, $reader, 'de');
    }
}
