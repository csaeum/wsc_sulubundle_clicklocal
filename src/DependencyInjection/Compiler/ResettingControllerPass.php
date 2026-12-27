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

namespace WSC\SuluClickLocal\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use WSC\SuluClickLocal\Mail\MailFactory;
use WSC\SuluClickLocal\Mail\MailTexts;
use WSC\SuluClickLocal\Security\ResettingController;

/**
 * Swaps the class of Sulu's "forgot password" controller for ours. Arguments, tags and visibility of Sulu's
 * definition stay as they are, only the class and one setter call are added.
 */
final class ResettingControllerPass implements CompilerPassInterface
{
    public const SERVICE_ID = 'sulu_security.resetting_controller';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(self::SERVICE_ID)) {
            return;
        }

        $container->getDefinition(self::SERVICE_ID)
            ->setClass(ResettingController::class)
            ->addMethodCall('setMailServices', [
                new Reference(MailFactory::class),
                new Reference(MailTexts::class),
                new Reference('router'),
            ]);
    }
}
