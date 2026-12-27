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

namespace WSC\SuluClickLocal\Tests\DependencyInjection;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\SecurityBundle\Controller\ResettingController as SuluResettingController;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use WSC\SuluClickLocal\DependencyInjection\Compiler\ResettingControllerPass;
use WSC\SuluClickLocal\Mail\MailFactory;
use WSC\SuluClickLocal\Mail\MailTexts;
use WSC\SuluClickLocal\Security\ResettingController;
use WSC\SuluClickLocal\WSCSuluClickLocalBundle;

final class ResettingControllerPassTest extends TestCase
{
    public function testTheClassIsSwappedAndSulusDefinitionStaysAsItWas(): void
    {
        $container = new ContainerBuilder();
        $sulu = (new Definition(SuluResettingController::class, ['a', 'b']))->setPublic(true)->addTag('sulu.context', ['context' => 'admin']);
        $container->setDefinition(ResettingControllerPass::SERVICE_ID, $sulu);

        (new ResettingControllerPass())->process($container);

        $definition = $container->getDefinition(ResettingControllerPass::SERVICE_ID);
        $this->assertSame(ResettingController::class, $definition->getClass());
        $this->assertSame(['a', 'b'], $definition->getArguments());
        $this->assertTrue($definition->isPublic());
        $this->assertSame(['sulu.context' => [['context' => 'admin']]], $definition->getTags());

        $calls = $definition->getMethodCalls();
        $this->assertCount(1, $calls);
        $this->assertSame('setMailServices', $calls[0][0]);
        $this->assertEquals([new Reference(MailFactory::class), new Reference(MailTexts::class), new Reference('router')], $calls[0][1]);
    }

    public function testWithoutSulusSecurityBundleNothingHappens(): void
    {
        $container = new ContainerBuilder();

        (new ResettingControllerPass())->process($container);

        $this->assertFalse($container->hasDefinition(ResettingControllerPass::SERVICE_ID));
    }

    public function testTheBundleRegistersThePass(): void
    {
        $container = new ContainerBuilder();
        (new WSCSuluClickLocalBundle())->build($container);

        $classes = \array_map(static fn (object $pass): string => $pass::class, $container->getCompilerPassConfig()->getBeforeOptimizationPasses());
        $this->assertContains(ResettingControllerPass::class, $classes);
    }
}
