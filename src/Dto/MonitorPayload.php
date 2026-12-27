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

namespace WSC\SuluClickLocal\Dto;

use WSC\SuluClickLocal\Entity\Ausrichtung;
use WSC\SuluClickLocal\Entity\LogoPosition;

/**
 * Validated input of the monitor form. Anything unexpected is rejected, nothing is cast silently.
 */
final readonly class MonitorPayload
{
    /** Names that must not be a monitor's sub domain: they are used by the site itself */
    private const RESERVED = ['www', 'admin', 'mail', 'ftp', 'api', 'cdn', 'static'];

    public function __construct(
        public string $name,
        public string $identifier,
        public int $intervalSeconds,
        public Ausrichtung $orientation,
        public int $width,
        public int $height,
        public ?int $maxSlidesPerMember,
        public bool $active,
        public LogoPosition $logoPosition = LogoPosition::DEFAULT,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws \InvalidArgumentException with a message for the admin user
     */
    public static function fromArray(array $data): self
    {
        $name = \is_string($data['name'] ?? null) ? \trim($data['name']) : '';
        if ('' === $name || \mb_strlen($name) > 100) {
            throw new \InvalidArgumentException('Bitte einen Namen angeben (höchstens 100 Zeichen).');
        }

        $identifier = \is_string($data['identifier'] ?? null) ? \strtolower(\trim($data['identifier'])) : '';
        if (1 !== \preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $identifier)) {
            throw new \InvalidArgumentException('Die Kennung darf nur Kleinbuchstaben, Ziffern und Bindestriche enthalten, ohne Bindestrich am Anfang oder Ende (sie wird zur Adresse des Monitors).');
        }
        if (\in_array($identifier, self::RESERVED, true)) {
            throw new \InvalidArgumentException('Diese Kennung ist für die Website selbst reserviert.');
        }

        $orientation = Ausrichtung::tryFrom(\is_string($data['orientation'] ?? null) ? $data['orientation'] : Ausrichtung::Quer->value);
        if (null === $orientation) {
            throw new \InvalidArgumentException('Ungültige Ausrichtung.');
        }

        $width = self::number($data['width'] ?? null, 'Breite', 320, 7680);
        $height = self::number($data['height'] ?? null, 'Höhe', 240, 7680);
        if (Ausrichtung::Quer === $orientation && $height > $width) {
            throw new \InvalidArgumentException('Querformat: Die Breite muss mindestens so groß sein wie die Höhe.');
        }
        if (Ausrichtung::Hoch === $orientation && $width > $height) {
            throw new \InvalidArgumentException('Hochformat: Die Höhe muss mindestens so groß sein wie die Breite.');
        }

        $logoPosition = LogoPosition::tryFrom(\is_string($data['logoPosition'] ?? null) ? $data['logoPosition'] : LogoPosition::DEFAULT->value);
        if (null === $logoPosition) {
            throw new \InvalidArgumentException('Ungültige Position des Logos.');
        }

        $quota = $data['maxSlidesPerMember'] ?? null;

        return new self(
            $name,
            $identifier,
            self::number($data['intervalSeconds'] ?? null, 'Intervall', 1, 300),
            $orientation,
            $width,
            $height,
            null === $quota || '' === $quota ? null : self::number($quota, 'Slides pro Mitglied', 0, 100000),
            \is_bool($data['active'] ?? true) ? ($data['active'] ?? true) : throw new \InvalidArgumentException('Ungültiger Wert für „Aktiv“.'),
            $logoPosition,
        );
    }

    private static function number(mixed $value, string $label, int $min, int $max): int
    {
        if (\is_string($value) && \ctype_digit($value)) {
            $value = (int) $value;
        }
        if (!\is_int($value) || $value < $min || $value > $max) {
            throw new \InvalidArgumentException(\sprintf('%s: bitte eine ganze Zahl von %d bis %d angeben.', $label, $min, $max));
        }

        return $value;
    }
}
