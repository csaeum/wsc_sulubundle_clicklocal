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

namespace WSC\SuluSchaufenster\Entity;

/**
 * What an admin decided about an object (issue #43).
 */
enum ProtokollAktion: string
{
    case Freigegeben = 'freigegeben';
    case Abgelehnt = 'abgelehnt';
    case Gesperrt = 'gesperrt';
}
