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

use WSC\SuluSchaufenster\Entity\MitgliedStatus;

/**
 * Validated input of the admin form. Anything unexpected is rejected, nothing is cast silently.
 */
final readonly class MitgliedPayload
{
    public function __construct(
        public ?int $accountId,
        public MitgliedStatus $status,
        public ?int $maxSlides,
        public ?int $maxSlidesPerMonitor,
        public bool $reviewRequired,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws \InvalidArgumentException with a message for the admin user
     */
    public static function fromArray(array $data, bool $accountRequired): self
    {
        $accountId = self::accountId($data['account'] ?? null);
        if ($accountRequired && null === $accountId) {
            throw new \InvalidArgumentException('Bitte eine Organisation wählen.');
        }

        $status = MitgliedStatus::tryFrom(\is_string($data['status'] ?? null) ? $data['status'] : MitgliedStatus::Aktiv->value);
        if (null === $status) {
            throw new \InvalidArgumentException('Ungültiger Status.');
        }

        $review = $data['reviewRequired'] ?? false;
        if (!\is_bool($review)) {
            throw new \InvalidArgumentException('Ungültiger Wert für „Prüfung erforderlich“.');
        }

        return new self(
            $accountId,
            $status,
            self::quota($data['maxSlides'] ?? null, 'Slides gesamt'),
            self::quota($data['maxSlidesPerMonitor'] ?? null, 'Slides pro Monitor'),
            $review,
        );
    }

    /**
     * The person who gets the login when a member is created (fields of the "new" form).
     *
     * @param array<string, mixed> $data
     *
     * @throws \InvalidArgumentException with a message for the admin user
     */
    public static function person(array $data): NewMember
    {
        $text = static function (string $key) use ($data): string {
            $value = $data[$key] ?? '';

            return \is_string($value) ? \trim($value) : throw new \InvalidArgumentException('Ungültige Angaben zur Kontaktperson.');
        };

        return new NewMember($text('contactFirstName'), $text('contactLastName'), $text('contactEmail'));
    }

    private static function accountId(mixed $value): ?int
    {
        if (\is_array($value)) {
            $value = $value['id'] ?? null;
        }
        if (null === $value || '' === $value) {
            return null;
        }
        if (\is_int($value) || (\is_string($value) && \ctype_digit($value))) {
            return (int) $value > 0 ? (int) $value : throw new \InvalidArgumentException('Ungültige Organisation.');
        }

        throw new \InvalidArgumentException('Ungültige Organisation.');
    }

    private static function quota(mixed $value, string $label): ?int
    {
        if (null === $value || '' === $value) {
            return null;
        }
        if (\is_string($value) && \ctype_digit($value)) {
            $value = (int) $value;
        }
        if (!\is_int($value) || $value < 0 || $value > 100000) {
            throw new \InvalidArgumentException(\sprintf('%s: bitte eine ganze Zahl von 0 bis 100000 angeben oder das Feld leer lassen.', $label));
        }

        return $value;
    }
}
