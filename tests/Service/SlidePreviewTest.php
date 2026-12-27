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
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\MediaBundle\Media\Manager\MediaManagerInterface;
use WSC\SuluClickLocal\Entity\Ausrichtung;
use WSC\SuluClickLocal\Entity\Monitor;
use WSC\SuluClickLocal\Service\SlideImageCheck;
use WSC\SuluClickLocal\Service\SlideMediaReader;
use WSC\SuluClickLocal\Service\SlidePreview;
use WSC\SuluClickLocal\Service\SlideshowLogo;

final class SlidePreviewTest extends TestCase
{
    public function testShowsThePictureInTheProportionsOfTheFirstMonitor(): void
    {
        $data = $this->preview(['collection' => 7, 'mime' => 'image/jpeg', 'bytes' => 500000, 'width' => 400, 'height' => 300], 7, [$this->monitor(Ausrichtung::Hoch, 1080, 1920)])
            ->build('Angebot', 5, [1], 3);

        self::assertSame([['url' => '/u/hoch.jpg', 'title' => 'Angebot']], $data['slides']);
        self::assertSame(['width' => 1080, 'height' => 1920], $data['frame']);
        self::assertNotEmpty($data['hints'], '400 × 300 is too small for a monitor of 1080 × 1920');
    }

    public function testGoodPictureHasNoHints(): void
    {
        $data = $this->preview(['collection' => 7, 'mime' => 'image/jpeg', 'bytes' => 500000, 'width' => 1920, 'height' => 1080], 7, [$this->monitor(Ausrichtung::Quer, 1920, 1080)])
            ->build('Angebot', 5, [1], 3);

        self::assertSame([], $data['hints']);
        self::assertSame('/u/quer.jpg', $data['slides'][0]['url']);
        self::assertSame('/u/logo.png', $data['logoUrl'], 'the member sees where the logo covers the picture');
    }

    public function testPictureOfAnotherMembersFolderIsNotShown(): void
    {
        $data = $this->preview(['collection' => 99, 'mime' => 'image/jpeg', 'bytes' => 1000, 'width' => 1920, 'height' => 1080], 7, [$this->monitor(Ausrichtung::Quer, 1920, 1080)])
            ->build('Fremd', 5, [1], 3);

        self::assertSame([], $data['slides']);
        self::assertSame(['Bitte ein Bild aus Ihrem eigenen Medien-Ordner wählen.'], $data['hints']);
    }

    public function testNoMonitorChosenAndNoPictureGiveHints(): void
    {
        $data = $this->preview(null, 7, [])->build('', 0, [], 3);

        self::assertSame([], $data['slides']);
        self::assertSame(['Noch kein Monitor gewählt: die Vorschau zeigt ein Querformat in Full HD.', 'Bitte ein Bild auswählen.'], $data['hints']);
        self::assertSame(['width' => 1920, 'height' => 1080], $data['frame']);
    }

    private function monitor(Ausrichtung $orientation, int $width, int $height): Monitor
    {
        return (new Monitor())->apply('Rathaus', 'rathaus', 5, $orientation, $width, $height, null, true);
    }

    /**
     * @param array{collection: int, mime: string, bytes: int, width: int, height: int}|null $info
     * @param list<Monitor>                                                                  $monitors
     */
    private function preview(?array $info, int $ownCollection, array $monitors): SlidePreview
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findBy')->willReturn($monitors);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);

        $media = $this->createStub(SlideMediaReader::class);
        $media->method('describe')->willReturn($info);
        $media->method('memberCollectionId')->willReturn($ownCollection);

        $mediaManager = $this->createStub(MediaManagerInterface::class);
        $mediaManager->method('getFormatUrls')->willReturn([5 => ['wsc_monitor_quer.jpg' => '/u/quer.jpg', 'wsc_monitor_hoch.jpg' => '/u/hoch.jpg']]);

        $logo = $this->createStub(SlideshowLogo::class);
        $logo->method('url')->willReturn('/u/logo.png');

        return new SlidePreview($entityManager, $mediaManager, $media, new SlideImageCheck(5), $logo, 'de');
    }
}
