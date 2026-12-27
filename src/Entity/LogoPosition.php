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

namespace WSC\SuluClickLocal\Entity;

/**
 * Where the logo of the installation stands on the screen of a monitor (issue #137): the four corners and the
 * middle of each side. The value is also the CSS class of the logo in the slideshow template.
 */
enum LogoPosition: string
{
    case ObenLinks = 'oben_links';
    case ObenMitte = 'oben_mitte';
    case ObenRechts = 'oben_rechts';
    case MitteLinks = 'mitte_links';
    case MitteRechts = 'mitte_rechts';
    case UntenLinks = 'unten_links';
    case UntenMitte = 'unten_mitte';
    case UntenRechts = 'unten_rechts';

    public const DEFAULT = self::ObenRechts;
}
