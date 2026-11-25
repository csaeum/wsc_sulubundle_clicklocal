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
 * A paused member keeps all data, but page, slides and login are switched off (see docs/entwurf-mitglieder.md).
 */
enum MitgliedStatus: string
{
    case Aktiv = 'aktiv';
    case Pausiert = 'pausiert';
}
