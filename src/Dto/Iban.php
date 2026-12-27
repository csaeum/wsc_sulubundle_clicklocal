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
 * An IBAN as the member types it (with spaces, in any case). Checked for the format and the check digits (mod 97).
 */
final class Iban
{
    /**
     * @return string the IBAN without spaces, in upper case
     *
     * @throws \InvalidArgumentException when it is not a valid IBAN
     */
    public static function normalize(string $value): string
    {
        $iban = \strtoupper(\str_replace(' ', '', $value));
        if (1 !== \preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/', $iban) || \strlen($iban) > 34 || !self::checksumIsValid($iban)) {
            throw new \InvalidArgumentException('IBAN: bitte eine gültige IBAN angeben.');
        }

        return $iban;
    }

    private static function checksumIsValid(string $iban): bool
    {
        $moved = \substr($iban, 4) . \substr($iban, 0, 4);
        $digits = '';
        foreach (\str_split($moved) as $char) {
            $digits .= \ctype_alpha($char) ? (string) (\ord($char) - 55) : $char;
        }

        // Piece by piece: the number is longer than an integer
        $rest = 0;
        foreach (\str_split($digits, 7) as $part) {
            $rest = (int) ($rest . $part) % 97;
        }

        return 1 === $rest;
    }
}
