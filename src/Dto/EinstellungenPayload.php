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

use WSC\SuluClickLocal\Mail\MailTexts;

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
        /** @var array<string, array{subject?: string, text?: string}> */
        public array $mailTexts = [],
        public ?string $mailName = null,
        public ?int $mailLogoId = null,
        public ?string $mailColor = null,
        public ?string $mailWebsite = null,
        public string $testMail = '',
        public ?int $siteLogoId = null,
        public ?string $utmSource = null,
        public ?string $utmMedium = null,
        public ?string $utmCampaign = null,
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
            MailTexts::fromForm($data),
            self::text($data['mailName'] ?? null, 'Name in den Mails', 190),
            self::mediaId($data['mailLogo'] ?? null),
            self::colour($data['mailColor'] ?? null),
            self::website($data['mailWebsite'] ?? null),
            self::testKey($data['testMail'] ?? null),
            self::mediaId($data['siteLogo'] ?? null),
            self::utmValue($data['utmSource'] ?? null, 'Quelle (utm_source)'),
            self::utmValue($data['utmMedium'] ?? null, 'Medium (utm_medium)'),
            self::utmValue($data['utmCampaign'] ?? null, 'Kampagne (utm_campaign)'),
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

    /**
     * A value of the utm parameters: letters, digits and . _ ~ - only, so it can stand in a URL as it is. Empty = default.
     */
    private static function utmValue(mixed $value, string $label): ?string
    {
        $value = \is_string($value) ? \trim($value) : '';
        if ('' === $value) {
            return null;
        }
        if (1 !== \preg_match('/^[A-Za-z0-9._~-]{1,100}$/', $value)) {
            throw new \InvalidArgumentException(\sprintf('%s: nur Buchstaben ohne Umlaute, Ziffern und die Zeichen . _ ~ - erlaubt (höchstens 100 Zeichen), oder das Feld leer lassen.', $label));
        }

        return $value;
    }

    private static function text(mixed $value, string $label, int $max): ?string
    {
        $value = \is_string($value) ? \trim($value) : '';
        if ('' === $value) {
            return null;
        }
        if (\mb_strlen($value) > $max) {
            throw new \InvalidArgumentException(\sprintf('%s: höchstens %d Zeichen.', $label, $max));
        }

        return $value;
    }

    /**
     * The single media selection sends {"id": 5} (or null).
     */
    private static function mediaId(mixed $value): ?int
    {
        $id = \is_array($value) ? ($value['id'] ?? null) : $value;

        return \is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }

    private static function colour(mixed $value): ?string
    {
        $value = self::text($value, 'Farbe', 7);
        if (null !== $value && 1 !== \preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
            throw new \InvalidArgumentException('Farbe: bitte im Format #rrggbb angeben, zum Beispiel #1a56db, oder das Feld leer lassen.');
        }

        return $value;
    }

    private static function website(mixed $value): ?string
    {
        $value = self::text($value, 'Website', 255);
        if (null !== $value && 1 !== \preg_match('#^https?://[^\s"<>]+$#i', $value)) {
            throw new \InvalidArgumentException('Website: bitte die vollständige Adresse mit https:// angeben oder das Feld leer lassen.');
        }

        return $value;
    }

    /**
     * Which mail to send as a test to the admin who saves: a key of the catalog or nothing.
     */
    private static function testKey(mixed $value): string
    {
        if (!\is_string($value) || '' === $value) {
            return '';
        }
        if (!isset(MailTexts::CATALOG[$value])) {
            throw new \InvalidArgumentException('Testmail: diese Mail gibt es nicht.');
        }

        return $value;
    }
}
