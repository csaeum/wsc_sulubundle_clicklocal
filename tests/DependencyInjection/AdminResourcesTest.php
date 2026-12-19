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

namespace WSC\SuluSchaufenster\Tests\DependencyInjection;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\Yaml\Yaml;
use WSC\SuluSchaufenster\DependencyInjection\WSCSuluSchaufensterExtension;

/**
 * Jeder Resource-Key, den eine Admin-Klasse in einer Ansicht nutzt, muss im Admin registriert sein.
 * Sonst bleibt die Seite im Browser beim Laden stehen ("There are no routes for the resourceKey").
 */
final class AdminResourcesTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function resources(): array
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new class () extends Extension {
            public function getAlias(): string
            {
                return 'sulu_admin';
            }

            public function load(array $configs, ContainerBuilder $container): void
            {
            }
        });

        (new WSCSuluSchaufensterExtension())->prepend($container);

        $configs = $container->getExtensionConfig('sulu_admin');
        self::assertNotEmpty($configs);

        return $configs[0]['resources'];
    }

    /**
     * @return list<string>
     */
    private function adminResourceKeys(): array
    {
        $keys = [];
        foreach (glob(\dirname(__DIR__, 2) . '/src/Admin/*Admin.php') ?: [] as $file) {
            if (0 < preg_match_all("/const (?:MONITORS_)?RESOURCE_KEY = '([a-z_]+)'/", (string) file_get_contents($file), $matches)) {
                $keys = [...$keys, ...$matches[1]];
            }
        }

        return $keys;
    }

    public function testEveryAdminResourceKeyIsRegistered(): void
    {
        $registered = array_keys($this->resources());
        $keys = $this->adminResourceKeys();

        self::assertNotEmpty($keys);
        foreach ($keys as $key) {
            self::assertContains($key, $registered, sprintf('Resource key "%s" is not registered in sulu_admin.resources.', $key));
        }
    }

    public function testEveryRegisteredRouteExists(): void
    {
        $routes = Yaml::parseFile(\dirname(__DIR__, 2) . '/src/Resources/config/routing_admin_api.yaml');

        foreach ($this->resources() as $key => $resource) {
            foreach ($resource['routes'] as $type => $name) {
                self::assertArrayHasKey($name, $routes, sprintf('Route "%s" (%s of "%s") does not exist.', $name, $type, $key));
            }
        }
    }
}
