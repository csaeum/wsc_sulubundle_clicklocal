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
 * Validated input of the form "Meine Organisation". The member edits only these fields, nothing else of the
 * account is reachable. Anything unexpected is rejected, nothing is cast silently.
 */
final readonly class OrganisationPayload
{
    /**
     * @param list<int>               $categoryIds
     * @param list<AddressData>|null  $addresses    null: not part of the data, nothing changes; an empty list removes all
     * @param list<BankAccountData>|null $bankAccounts same
     */
    public function __construct(
        public string $name,
        public ?int $logoId,
        public array $categoryIds,
        public ?ContactDetailsData $contactDetails = null,
        public ?array $addresses = null,
        public ?array $bankAccounts = null,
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

        $details = $data['contactDetails'] ?? null;
        if (null !== $details && !\is_array($details)) {
            throw new \InvalidArgumentException('Kontaktdaten: ungültiger Wert.');
        }

        return new self(
            $name,
            self::logoId($data['logo'] ?? null),
            self::categoryIds($data['categories'] ?? []),
            null === $details ? null : ContactDetailsData::fromArray($details),
            self::cards($data, 'addresses', 5, 'Adressen', AddressData::fromArray(...)),
            self::cards($data, 'bankAccounts', 3, 'Bankkonten', BankAccountData::fromArray(...)),
        );
    }

    private static function text(mixed $value, string $label, int $maxLength): ?string
    {
        return FieldCheck::text($value, $label, $maxLength);
    }

    /**
     * @template T of object
     *
     * @param array<string, mixed>        $data
     * @param callable(array<mixed>): T   $build
     *
     * @return list<T>|null null when the key is missing
     */
    private static function cards(array $data, string $key, int $max, string $label, callable $build): ?array
    {
        if (!\array_key_exists($key, $data)) {
            return null;
        }
        $cards = $data[$key];
        if (!\is_array($cards) || !\array_is_list($cards) || \count($cards) > $max) {
            throw new \InvalidArgumentException(\sprintf('%s: höchstens %d Einträge.', $label, $max));
        }

        $result = [];
        $ids = [];
        foreach ($cards as $card) {
            if (!\is_array($card)) {
                throw new \InvalidArgumentException(\sprintf('%s: ungültiger Eintrag.', $label));
            }
            $item = $build($card);
            $id = $item->id ?? null;
            if (null !== $id) {
                if (\in_array($id, $ids, true)) {
                    throw new \InvalidArgumentException(\sprintf('%s: ein Eintrag kommt doppelt vor.', $label));
                }
                $ids[] = $id;
            }
            $result[] = $item;
        }

        return $result;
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
