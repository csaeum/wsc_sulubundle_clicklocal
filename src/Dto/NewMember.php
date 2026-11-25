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
 * What the provisioner needs besides the member's organisation: the person who gets the login.
 * The e-mail address is also the user name.
 */
final readonly class NewMember
{
    public function __construct(
        public string $firstName,
        public string $lastName,
        public string $email,
        public string $locale = 'de',
    ) {
        if ('' === \trim($firstName) || '' === \trim($lastName)) {
            throw new \InvalidArgumentException('Bitte Vor- und Nachnamen der Kontaktperson angeben.');
        }
        if (false === \filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Bitte eine gültige E-Mail-Adresse der Kontaktperson angeben.');
        }
    }
}
