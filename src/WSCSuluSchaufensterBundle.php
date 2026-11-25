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

namespace WSC\SuluSchaufenster;

use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\HttpKernel\Bundle\Bundle;
use WSC\SuluSchaufenster\DependencyInjection\WSCSuluSchaufensterExtension;

/**
 * Sulu bundle for members, monitors and the slideshow with approval workflow.
 *
 * Entities, admin views, workflow, notifications and the slideshow controller
 * are added step by step, see Projekt.md and the issues of the repository.
 */
final class WSCSuluSchaufensterBundle extends Bundle
{
    /**
     * The alias "wsc_sulu_schaufenster" is derived from the package name, not from the class name.
     */
    public function getContainerExtension(): ExtensionInterface
    {
        $extension = $this->extension;
        if (!$extension instanceof ExtensionInterface) {
            $extension = $this->extension = new WSCSuluSchaufensterExtension();
        }

        return $extension;
    }
}
