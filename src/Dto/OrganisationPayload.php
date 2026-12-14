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
 * Validated input of the form "Meine Organisation". The member edits only these fields, nothing else of the
 * account is reachable. Anything unexpected is rejected, nothing is cast silently.
 */
final readonly class OrganisationPayload
{
    /**
     * @param list<int> $categoryIds
     */
    public function __construct(
        public string $name,
        public ?string $email,
        public ?string $phone,
        public ?string $website,
        public ?string $street,
        public ?string $number,
        public ?string $zip,
        public ?string $city,
        public ?int $logoId,
        public array $categoryIds,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws \InvalidArgumentException with a message for the member
     */
    public static function fromArray(array $data): self
    {
        $name = self::text($data['name'] ?? null, 'Name', 190);
        if (null === $name) {
            throw new \InvalidArgumentException('Bitte einen Namen angeben.');
        }

        $email = self::text($data['email'] ?? null, 'E-Mail', 190);
        if (null !== $email && false === \filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Bitte eine gültige E-Mail-Adresse angeben.');
        }

        $phone = self::text($data['phone'] ?? null, 'Telefon', 40);
        if (null !== $phone && 1 !== \preg_match('/^[0-9 +\-\/().]{3,40}$/', $phone)) {
            throw new \InvalidArgumentException('Telefon: nur Ziffern, Leerzeichen und + - / ( ) . sind erlaubt.');
        }

        $website = self::text($data['website'] ?? null, 'Webseite', 255);
        if (null !== $website && (1 !== \preg_match('#^https?://#i', $website) || false === \filter_var($website, \FILTER_VALIDATE_URL))) {
            throw new \InvalidArgumentException('Webseite: bitte mit https:// oder http:// angeben.');
        }

        return new self(
            $name,
            $email,
            $phone,
            $website,
            self::text($data['street'] ?? null, 'Straße', 190),
            self::text($data['number'] ?? null, 'Hausnummer', 20),
            self::text($data['zip'] ?? null, 'PLZ', 10),
            self::text($data['city'] ?? null, 'Ort', 100),
            self::logoId($data['logo'] ?? null),
            self::categoryIds($data['categories'] ?? []),
        );
    }

    private static function text(mixed $value, string $label, int $maxLength): ?string
    {
        if (null === $value) {
            return null;
        }
        if (!\is_string($value)) {
            throw new \InvalidArgumentException(\sprintf('%s: ungültiger Wert.', $label));
        }

        // Check before trimming: trim() would silently strip a trailing NUL byte or newline
        if (1 === \preg_match('/[\x00-\x1F\x7F]/', $value)) {
            throw new \InvalidArgumentException(\sprintf('%s: keine Steuerzeichen erlaubt.', $label));
        }

        $value = \trim($value, ' ');
        if ('' === $value) {
            return null;
        }
        if (\mb_strlen($value) > $maxLength) {
            throw new \InvalidArgumentException(\sprintf('%s: höchstens %d Zeichen.', $label, $maxLength));
        }

        return $value;
    }

    private static function logoId(mixed $value): ?int
    {
        if (\is_array($value)) {
            $value = $value['id'] ?? null;
        }
        if (null === $value || '' === $value) {
            return null;
        }
        if (\is_int($value) && $value > 0) {
            return $value;
        }
        if (\is_string($value) && \ctype_digit($value) && (int) $value > 0) {
            return (int) $value;
        }

        throw new \InvalidArgumentException('Logo: ungültige Auswahl.');
    }

    /**
     * @return list<int>
     */
    private static function categoryIds(mixed $value): array
    {
        if (!\is_array($value) || \count($value) > 10) {
            throw new \InvalidArgumentException('Branche: höchstens 10 Einträge.');
        }

        $ids = [];
        foreach ($value as $id) {
            if (!\is_int($id) || $id <= 0) {
                throw new \InvalidArgumentException('Branche: ungültige Auswahl.');
            }
            $ids[] = $id;
        }

        return \array_values(\array_unique($ids));
    }
}
