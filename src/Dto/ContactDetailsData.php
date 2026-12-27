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
 * The contact details of the organisation as the Sulu form sends them (key "contactDetails"): e-mail addresses,
 * phone numbers, fax numbers, websites and social media profiles, each with a type. Every value is checked here; the
 * lists are handed on to Sulu's own account manager in its array format.
 */
final readonly class ContactDetailsData
{
    private const MAX_PER_KIND = 5;

    /**
     * @param list<array<string, int|string>> $emails
     * @param list<array<string, int|string>> $phones
     * @param list<array<string, int|string>> $faxes
     * @param list<array<string, int|string>> $websites
     * @param list<array<string, int|string>> $socialMedia
     */
    public function __construct(
        public array $emails,
        public array $phones,
        public array $faxes,
        public array $websites,
        public array $socialMedia,
    ) {
    }

    /**
     * @param array<mixed> $data
     *
     * @throws \InvalidArgumentException
     */
    public static function fromArray(array $data): self
    {
        return new self(
            self::entries($data, 'emails', 'E-Mail', 'email', 'emailType', self::email(...)),
            self::entries($data, 'phones', 'Telefon', 'phone', 'phoneType', self::phone(...)),
            self::entries($data, 'faxes', 'Fax', 'fax', 'faxType', self::phone(...)),
            self::entries($data, 'websites', 'Webseite', 'website', 'websiteType', self::website(...)),
            self::entries($data, 'socialMedia', 'Social Media', 'username', 'socialMediaType', self::username(...)),
        );
    }

    /**
     * Entries without a value are dropped (Sulu does the same): an empty card is just not saved.
     *
     * @param array<mixed>                     $data
     * @param callable(string, string): string $check
     *
     * @return list<array<string, int|string>>
     *
     * @throws \InvalidArgumentException
     */
    private static function entries(array $data, string $key, string $label, string $valueKey, string $typeKey, callable $check): array
    {
        $list = $data[$key] ?? [];
        if (!\is_array($list) || !\array_is_list($list) || \count($list) > self::MAX_PER_KIND) {
            throw new \InvalidArgumentException(\sprintf('%s: höchstens %d Einträge.', $label, self::MAX_PER_KIND));
        }

        $result = [];
        $ids = [];
        foreach ($list as $entry) {
            if (!\is_array($entry)) {
                throw new \InvalidArgumentException(\sprintf('%s: ungültiger Eintrag.', $label));
            }
            $value = FieldCheck::text($entry[$valueKey] ?? null, $label, 255);
            if (null === $value) {
                continue;
            }
            $type = FieldCheck::optionalId($entry[$typeKey] ?? null, $label . ': Art');
            if (null === $type) {
                throw new \InvalidArgumentException(\sprintf('%s: bitte eine Art wählen.', $label));
            }
            $item = [$valueKey => $check($value, $label), $typeKey => $type];
            $id = FieldCheck::optionalId($entry['id'] ?? null, $label);
            if (null !== $id) {
                if (\in_array($id, $ids, true)) {
                    throw new \InvalidArgumentException(\sprintf('%s: ein Eintrag kommt doppelt vor.', $label));
                }
                $ids[] = $id;
                $item['id'] = $id;
            }
            $result[] = $item;
        }

        return $result;
    }

    private static function email(string $value, string $label): string
    {
        if (\mb_strlen($value) > 190 || false === \filter_var($value, \FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Bitte eine gültige E-Mail-Adresse angeben.');
        }

        return $value;
    }

    private static function phone(string $value, string $label): string
    {
        if (1 !== \preg_match('/^[0-9 +\-\/().]{3,40}$/', $value)) {
            throw new \InvalidArgumentException(\sprintf('%s: nur Ziffern, Leerzeichen und + - / ( ) . sind erlaubt.', $label));
        }

        return $value;
    }

    private static function website(string $value, string $label): string
    {
        if (1 !== \preg_match('#^https?://#i', $value) || false === \filter_var($value, \FILTER_VALIDATE_URL)) {
            throw new \InvalidArgumentException('Webseite: bitte mit https:// oder http:// angeben.');
        }

        return $value;
    }

    private static function username(string $value, string $label): string
    {
        if (\mb_strlen($value) > 190) {
            throw new \InvalidArgumentException('Social Media: höchstens 190 Zeichen.');
        }

        return $value;
    }
}
