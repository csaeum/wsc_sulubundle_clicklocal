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

namespace WSC\SuluSchaufenster\Dto;

/**
 * Validated input of the form "Allgemein". An empty field is null (the fixed default applies).
 */
final readonly class EinstellungenPayload
{
    public function __construct(
        public ?int $maxSlides,
        public ?int $maxSlidesPerMonitor,
        public ?int $entryRetentionDays,
        public ?int $formMinSeconds,
        public bool $slideReviewRequired = false,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws \InvalidArgumentException with a message for the admin user
     */
    public static function fromArray(array $data): self
    {
        return new self(
            self::number($data['maxSlides'] ?? null, 'Slides gesamt', 100000),
            self::number($data['maxSlidesPerMonitor'] ?? null, 'Slides pro Monitor', 100000),
            self::number($data['entryRetentionDays'] ?? null, 'Löschfrist', 3650),
            self::number($data['formMinSeconds'] ?? null, 'Mindestzeit', 60),
            \filter_var($data['slideReviewRequired'] ?? false, \FILTER_VALIDATE_BOOLEAN),
        );
    }

    private static function number(mixed $value, string $label, int $max): ?int
    {
        if (null === $value || '' === $value) {
            return null;
        }
        if (\is_string($value) && \ctype_digit($value)) {
            $value = (int) $value;
        }
        if (!\is_int($value) || $value < 0 || $value > $max) {
            throw new \InvalidArgumentException(\sprintf('%s: bitte eine ganze Zahl von 0 bis %d angeben oder das Feld leer lassen.', $label, $max));
        }

        return $value;
    }
}
