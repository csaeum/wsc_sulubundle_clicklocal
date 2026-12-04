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
 * Validated input of the member's slide form.
 */
final readonly class SlidePayload
{
    /**
     * @param list<int> $monitorIds
     */
    public function __construct(
        public string $title,
        public int $mediaId,
        public array $monitorIds,
        public bool $active,
        public bool $draft,
        public ?\DateTimeImmutable $validFrom,
        public ?\DateTimeImmutable $validTo,
        public bool $rightsConfirmed,
        public bool $peopleShown,
        public bool $peopleConsent,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws \InvalidArgumentException with a message for the member
     */
    public static function fromArray(array $data): self
    {
        $title = \is_string($data['title'] ?? null) ? \trim($data['title']) : '';
        if ('' === $title || \mb_strlen($title) > 150) {
            throw new \InvalidArgumentException('Bitte einen Titel mit höchstens 150 Zeichen angeben.');
        }

        $image = $data['image'] ?? null;
        $mediaId = \is_array($image) ? ($image['id'] ?? null) : $image;
        if (\is_string($mediaId) && \ctype_digit($mediaId)) {
            $mediaId = (int) $mediaId;
        }
        if (!\is_int($mediaId) || $mediaId < 1) {
            throw new \InvalidArgumentException('Bitte ein Bild auswählen.');
        }

        $monitors = $data['monitors'] ?? [];
        if (!\is_array($monitors)) {
            throw new \InvalidArgumentException('Die Auswahl der Monitore ist ungültig.');
        }
        $monitorIds = [];
        foreach ($monitors as $id) {
            if (\is_array($id)) {
                $id = $id['id'] ?? null;
            }
            if (\is_string($id) && \ctype_digit($id)) {
                $id = (int) $id;
            }
            if (!\is_int($id) || $id < 1) {
                throw new \InvalidArgumentException('Die Auswahl der Monitore ist ungültig.');
            }
            $monitorIds[$id] = $id;
        }

        return new self(
            $title,
            $mediaId,
            \array_values($monitorIds),
            self::flag($data['active'] ?? true),
            self::flag($data['draft'] ?? false),
            self::date($data['validFrom'] ?? null, 'Gültig von'),
            self::date($data['validTo'] ?? null, 'Gültig bis'),
            self::flag($data['rightsConfirmed'] ?? false),
            self::flag($data['peopleShown'] ?? false),
            self::flag($data['peopleConsent'] ?? false),
        );
    }

    private static function flag(mixed $value): bool
    {
        return \filter_var($value, \FILTER_VALIDATE_BOOLEAN);
    }

    private static function date(mixed $value, string $label): ?\DateTimeImmutable
    {
        if (null === $value || '' === $value) {
            return null;
        }
        if (!\is_string($value)) {
            throw new \InvalidArgumentException(\sprintf('%s: bitte ein gültiges Datum angeben.', $label));
        }
        try {
            // The browser sends its own offset. Stored and compared is the time of the server, so the zone is unified here
            return (new \DateTimeImmutable($value))->setTimezone(new \DateTimeZone(\date_default_timezone_get()));
        } catch (\Exception) {
            throw new \InvalidArgumentException(\sprintf('%s: bitte ein gültiges Datum angeben.', $label));
        }
    }
}
