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
 * Checks of single form values, shared by the payload classes. Nothing is cast silently: an unexpected type or a
 * control character is rejected with a message for the member.
 */
final class FieldCheck
{
    /**
     * @throws \InvalidArgumentException
     */
    public static function text(mixed $value, string $label, int $maxLength): ?string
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

    /**
     * A free text that may have line breaks (a note).
     *
     * @throws \InvalidArgumentException
     */
    public static function multilineText(mixed $value, string $label, int $maxLength): ?string
    {
        if (null === $value) {
            return null;
        }
        if (!\is_string($value)) {
            throw new \InvalidArgumentException(\sprintf('%s: ungültiger Wert.', $label));
        }
        if (1 === \preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            throw new \InvalidArgumentException(\sprintf('%s: keine Steuerzeichen erlaubt.', $label));
        }

        $value = \trim($value);
        if ('' === $value) {
            return null;
        }
        if (\mb_strlen($value) > $maxLength) {
            throw new \InvalidArgumentException(\sprintf('%s: höchstens %d Zeichen.', $label, $maxLength));
        }

        return $value;
    }

    /**
     * @throws \InvalidArgumentException
     */
    public static function optionalId(mixed $value, string $label): ?int
    {
        if (null === $value || '' === $value) {
            return null;
        }
        if (\is_int($value) && $value > 0) {
            return $value;
        }

        throw new \InvalidArgumentException(\sprintf('%s: ungültige Auswahl.', $label));
    }

    /**
     * Only real booleans (or null for "not set"): a text such as "false" is rejected, not read as true.
     *
     * @throws \InvalidArgumentException
     */
    public static function bool(mixed $value, string $label): bool
    {
        if (null === $value) {
            return false;
        }
        if (\is_bool($value)) {
            return $value;
        }

        throw new \InvalidArgumentException(\sprintf('%s: ungültiger Wert.', $label));
    }
}
