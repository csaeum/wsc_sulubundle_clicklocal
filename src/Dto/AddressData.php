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

/**
 * One address card of the organisation, as the card form of Sulu sends it. The main address (primaryAddress) is the one
 * the member page shows, the others are never output.
 */
final readonly class AddressData
{
    public function __construct(
        public ?int $id,
        public int $addressType,
        public ?string $title,
        public ?string $street,
        public ?string $number,
        public ?string $addition,
        public ?string $zip,
        public ?string $city,
        public ?string $state,
        public ?string $countryCode,
        public ?string $postboxNumber,
        public ?string $postboxPostcode,
        public ?string $postboxCity,
        public ?float $latitude,
        public ?float $longitude,
        public ?string $note,
        public bool $billingAddress,
        public bool $deliveryAddress,
        public bool $primaryAddress,
    ) {
    }

    /**
     * @param array<mixed> $data one card of the form
     *
     * @throws \InvalidArgumentException
     */
    public static function fromArray(array $data): self
    {
        $type = FieldCheck::optionalId($data['addressType'] ?? null, 'Adresse: Art');
        if (null === $type) {
            throw new \InvalidArgumentException('Adresse: bitte eine Art wählen.');
        }

        return new self(
            FieldCheck::optionalId($data['id'] ?? null, 'Adresse'),
            $type,
            FieldCheck::text($data['title'] ?? null, 'Adresse: Titel', 250),
            FieldCheck::text($data['street'] ?? null, 'Adresse: Straße', 150),
            FieldCheck::text($data['number'] ?? null, 'Adresse: Hausnummer', 60),
            FieldCheck::text($data['addition'] ?? null, 'Adresse: Zusatz', 60),
            FieldCheck::text($data['zip'] ?? null, 'Adresse: PLZ', 60),
            FieldCheck::text($data['city'] ?? null, 'Adresse: Ort', 60),
            FieldCheck::text($data['state'] ?? null, 'Adresse: Bundesland', 60),
            self::countryCode($data['countryCode'] ?? null),
            FieldCheck::text($data['postboxNumber'] ?? null, 'Adresse: Postfach', 100),
            FieldCheck::text($data['postboxPostcode'] ?? null, 'Adresse: Postfach-PLZ', 100),
            FieldCheck::text($data['postboxCity'] ?? null, 'Adresse: Postfach-Ort', 100),
            self::coordinate($data['latitude'] ?? null, 'Breitengrad', 90.0),
            self::coordinate($data['longitude'] ?? null, 'Längengrad', 180.0),
            FieldCheck::multilineText($data['note'] ?? null, 'Adresse: Notiz', 2000),
            FieldCheck::bool($data['billingAddress'] ?? null, 'Adresse: Rechnungsadresse'),
            FieldCheck::bool($data['deliveryAddress'] ?? null, 'Adresse: Lieferadresse'),
            FieldCheck::bool($data['primaryAddress'] ?? null, 'Adresse: Hauptadresse'),
        );
    }

    private static function countryCode(mixed $value): ?string
    {
        $code = FieldCheck::text($value, 'Adresse: Land', 5);
        if (null === $code) {
            return null;
        }
        if (!\Symfony\Component\Intl\Countries::exists($code)) {
            throw new \InvalidArgumentException('Adresse: unbekanntes Land.');
        }

        return $code;
    }

    private static function coordinate(mixed $value, string $label, float $limit): ?float
    {
        if (null === $value || '' === $value) {
            return null;
        }
        if (!\is_int($value) && !\is_float($value)) {
            throw new \InvalidArgumentException(\sprintf('Adresse: %s ist ungültig.', $label));
        }
        $number = (float) $value;
        if ($number < -$limit || $number > $limit) {
            throw new \InvalidArgumentException(\sprintf('Adresse: %s ist ungültig.', $label));
        }

        return $number;
    }
}
