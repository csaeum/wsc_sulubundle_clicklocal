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
 * Where a slide stands in the approval. Only "freigegeben" slides run on the monitors.
 */
enum SlideStatus: string
{
    case Entwurf = 'entwurf';
    case ZurPruefung = 'zur_pruefung';
    case Freigegeben = 'freigegeben';
    case Abgelehnt = 'abgelehnt';
}
