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

namespace WSC\SuluClickLocal\Service;

use Doctrine\ORM\EntityManagerInterface;
use Sulu\Bundle\MediaBundle\Media\Manager\MediaManagerInterface;
use WSC\SuluClickLocal\Entity\Ausrichtung;
use WSC\SuluClickLocal\Entity\LogoPosition;
use WSC\SuluClickLocal\Entity\Monitor;

/**
 * What the preview of a slide shows: the picture as it will look on the first chosen monitor (same scaled copy, same
 * page as the slideshow) and what is wrong with it. The data comes from the form and may be unsaved, so the
 * picture is checked again: it has to lie in the folder of the member.
 */
class SlidePreview
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MediaManagerInterface $mediaManager,
        private readonly SlideMediaReader $media,
        private readonly SlideImageCheck $imageCheck,
        private readonly SlideshowLogo $logo,
        private readonly string $locale,
    ) {
    }

    /**
     * @param list<int> $monitorIds
     *
     * @return array{preview: true, name: string, title: string, slides: list<array{url: string, title: string}>, frame: array{width: int, height: int}, hints: list<string>, intervalSeconds: int, reloadAfterSeconds: int, logoUrl: string, logoPosition: string}
     */
    public function build(string $title, int $mediaId, array $monitorIds, int $mitgliedId): array
    {
        $monitors = [];
        if ([] !== $monitorIds) {
            /** @var list<Monitor> $monitors */
            $monitors = $this->entityManager->getRepository(Monitor::class)->findBy(['id' => $monitorIds, 'active' => true], ['name' => 'ASC']);
        }
        $first = $monitors[0] ?? null;
        $hints = [];
        if (null === $first) {
            $hints[] = 'Noch kein Monitor gewählt: die Vorschau zeigt ein Querformat in Full HD.';
        }

        $slides = [];
        $info = $mediaId > 0 ? $this->media->describe($mediaId) : null;
        $own = $this->media->memberCollectionId($mitgliedId);
        if (null === $info) {
            $hints[] = 'Bitte ein Bild auswählen.';
        } elseif (null === $own || ($info['collection'] !== $own && !$this->media->isInTree($info['collection'], $own))) {
            $hints[] = 'Bitte ein Bild aus Ihrem eigenen Medien-Ordner wählen.';
        } else {
            $hints = [...$hints, ...$this->imageCheck->check($info['mime'], $info['bytes'], $info['width'], $info['height'], $monitors)];

            $format = (Ausrichtung::Hoch === $first?->getOrientation() ? 'wsc_monitor_hoch' : 'wsc_monitor_quer') . '.jpg';
            $url = $this->mediaManager->getFormatUrls([$mediaId], $this->locale)[$mediaId][$format] ?? null;
            if (\is_string($url) && '' !== $url) {
                $slides[] = ['url' => $url, 'title' => $title];
            }
        }

        return [
            'preview' => true,
            'name' => $first?->getName() ?? 'Vorschau',
            'title' => $title,
            'slides' => $slides,
            'frame' => ['width' => $first?->getWidth() ?? 1920, 'height' => $first?->getHeight() ?? 1080],
            'hints' => $hints,
            'intervalSeconds' => 5,
            'reloadAfterSeconds' => 0,
            // The member sees where the logo of the installation will cover the picture
            'logoUrl' => $this->logo->url(),
            'logoPosition' => ($first?->getLogoPosition() ?? LogoPosition::DEFAULT)->value,
        ];
    }
}
