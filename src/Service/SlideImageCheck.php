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

use WSC\SuluSchaufenster\Entity\Monitor;

/**
 * Checks a picture against the rules for slides: file type, file size and, for every chosen monitor, the
 * smallest size that still looks fine (half of the screen's sides, see Monitor::minimumSize()).
 */
class SlideImageCheck
{
    /** @var array<string, string> mime type => name shown to the member */
    public const FORMATS = [
        'image/jpeg' => 'JPEG',
        'image/png' => 'PNG',
        'image/webp' => 'WebP',
    ];

    public function __construct(private readonly int $maxFileSizeMegabytes)
    {
    }

    /**
     * @param list<Monitor> $monitors the monitors the slide is meant for
     *
     * @return list<string> what is wrong, empty when the picture is fine
     */
    public function check(string $mimeType, int $bytes, int $width, int $height, array $monitors): array
    {
        $problems = [];

        if (!isset(self::FORMATS[$mimeType])) {
            $problems[] = \sprintf('Dieses Dateiformat ist nicht erlaubt. Bitte ein Bild als %s hochladen.', \implode(', ', self::FORMATS));
        }

        $max = $this->maxFileSizeMegabytes * 1024 * 1024;
        if ($max > 0 && $bytes > $max) {
            $problems[] = \sprintf('Die Datei ist mit %s MB zu groß. Erlaubt sind höchstens %d MB.', \number_format($bytes / 1048576, 1, ',', ''), $this->maxFileSizeMegabytes);
        }

        foreach ($monitors as $monitor) {
            $minimum = $monitor->minimumSize();
            if ($width < $minimum['width'] || $height < $minimum['height']) {
                $recommended = $monitor->recommendedSize();
                $problems[] = \sprintf(
                    'Das Bild ist mit %d × %d Pixeln zu klein für den Monitor „%s“. Mindestens %d × %d, besser %d × %d Pixel.',
                    $width,
                    $height,
                    $monitor->getName(),
                    $minimum['width'],
                    $minimum['height'],
                    $recommended['width'],
                    $recommended['height'],
                );
            }
        }

        return $problems;
    }
}
