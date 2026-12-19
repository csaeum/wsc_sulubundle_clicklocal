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

namespace WSC\SuluSchaufenster\DependencyInjection;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use WSC\SuluSchaufenster\Admin\AdminSlidesAdmin;
use WSC\SuluSchaufenster\Admin\EinstellungenAdmin;
use WSC\SuluSchaufenster\Admin\MeineAnfragenAdmin;
use WSC\SuluSchaufenster\Admin\MeineOrganisationAdmin;
use WSC\SuluSchaufenster\Admin\MeineSlidesAdmin;
use WSC\SuluSchaufenster\Admin\MitgliedAdmin;
use WSC\SuluSchaufenster\Admin\MonitorAdmin;
use WSC\SuluSchaufenster\Admin\ProtokollAdmin;
use WSC\SuluSchaufenster\Admin\SeitenPruefungAdmin;
use WSC\SuluSchaufenster\Admin\SlidePruefungAdmin;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Entity\Monitor;

/**
 * Registers services, bundle migrations and the admin resources (lists, forms, routes of the member resource).
 */
final class WSCSuluSchaufensterExtension extends Extension implements PrependExtensionInterface
{
    public const ALIAS = 'wsc_sulu_schaufenster';

    public const MIGRATIONS_NAMESPACE = 'WSC\\SuluSchaufenster\\Migrations';

    public function prepend(ContainerBuilder $container): void
    {
        $resources = \dirname(__DIR__) . '/Resources/config';

        if ($container->hasExtension('doctrine_migrations')) {
            $container->prependExtensionConfig('doctrine_migrations', [
                'migrations_paths' => [self::MIGRATIONS_NAMESPACE => \dirname(__DIR__) . '/Migrations'],
            ]);
        }

        if ($container->hasExtension('sulu_media')) {
            // Scaled-down copies for the monitors, see the comment in the file
            $container->prependExtensionConfig('sulu_media', [
                'image_format_files' => [$resources . '/image-formats.xml'],
            ]);
        }

        if ($container->hasExtension('sulu_admin')) {
            $container->prependExtensionConfig('sulu_admin', [
                'lists' => ['directories' => [$resources . '/lists']],
                'forms' => ['directories' => [$resources . '/forms']],
                'field_type_options' => [
                    'selection' => [
                        // The monitors a member chooses for a slide: a list with check marks
                        'wsc_monitor_selection' => [
                            'default_type' => 'list',
                            'resource_key' => MeineSlidesAdmin::MONITORS_RESOURCE_KEY,
                            'types' => [
                                'list' => [
                                    'adapter' => 'table',
                                    'list_key' => MeineSlidesAdmin::MONITORS_RESOURCE_KEY,
                                ],
                            ],
                        ],
                    ],
                ],
                'resources' => [
                    Mitglied::RESOURCE_KEY => [
                        'routes' => [
                            'list' => 'wsc_schaufenster.get_mitglieder',
                            'detail' => 'wsc_schaufenster.get_mitglied',
                        ],
                        'views' => [
                            'list' => MitgliedAdmin::LIST_VIEW,
                            'detail' => MitgliedAdmin::EDIT_FORM_VIEW,
                        ],
                    ],
                    Monitor::RESOURCE_KEY => [
                        'routes' => [
                            'list' => 'wsc_schaufenster.get_monitore',
                            'detail' => 'wsc_schaufenster.get_monitor',
                        ],
                        'views' => [
                            'list' => MonitorAdmin::LIST_VIEW,
                            'detail' => MonitorAdmin::EDIT_FORM_VIEW,
                        ],
                    ],
                    MeineSlidesAdmin::RESOURCE_KEY => [
                        'routes' => [
                            'list' => 'wsc_schaufenster.get_meine_slides',
                            'detail' => 'wsc_schaufenster.get_meine_slide',
                        ],
                        'views' => [
                            'list' => MeineSlidesAdmin::LIST_VIEW,
                            'detail' => MeineSlidesAdmin::EDIT_FORM_VIEW,
                        ],
                    ],
                    SlidePruefungAdmin::RESOURCE_KEY => [
                        'routes' => [
                            'list' => 'wsc_schaufenster.get_slides_pruefen',
                            'detail' => 'wsc_schaufenster.get_slide_pruefung',
                        ],
                        'views' => [
                            'list' => SlidePruefungAdmin::LIST_VIEW,
                            'detail' => SlidePruefungAdmin::EDIT_FORM_VIEW,
                        ],
                    ],
                    SeitenPruefungAdmin::RESOURCE_KEY => [
                        'routes' => [
                            'list' => 'wsc_schaufenster.get_seiten_pruefen',
                            'detail' => 'wsc_schaufenster.get_seite_pruefung',
                        ],
                        'views' => [
                            'list' => SeitenPruefungAdmin::LIST_VIEW,
                            'detail' => SeitenPruefungAdmin::EDIT_FORM_VIEW,
                        ],
                    ],
                    ProtokollAdmin::RESOURCE_KEY => [
                        'routes' => [
                            'list' => 'wsc_schaufenster.get_protokoll',
                        ],
                    ],
                    AdminSlidesAdmin::RESOURCE_KEY => [
                        'routes' => [
                            'list' => 'wsc_schaufenster.get_admin_slides',
                            'detail' => 'wsc_schaufenster.get_admin_slide',
                        ],
                        'views' => [
                            'list' => AdminSlidesAdmin::LIST_VIEW,
                            'detail' => AdminSlidesAdmin::EDIT_FORM_VIEW,
                        ],
                    ],
                    MeineSlidesAdmin::MONITORS_RESOURCE_KEY => [
                        'routes' => [
                            'list' => 'wsc_schaufenster.get_meine_monitore',
                        ],
                    ],
                    MeineAnfragenAdmin::RESOURCE_KEY => [
                        'routes' => [
                            'list' => 'wsc_schaufenster.get_meine_anfragen',
                            'detail' => 'wsc_schaufenster.delete_meine_anfrage',
                        ],
                    ],
                    EinstellungenAdmin::RESOURCE_KEY => [
                        'routes' => [
                            'detail' => 'wsc_schaufenster.get_einstellungen',
                        ],
                        'views' => [
                            'detail' => EinstellungenAdmin::VIEW,
                        ],
                    ],
                    MeineOrganisationAdmin::RESOURCE_KEY => [
                        'routes' => [
                            'detail' => 'wsc_schaufenster.get_meine_organisation',
                        ],
                        'views' => [
                            'detail' => MeineOrganisationAdmin::VIEW,
                        ],
                    ],
                ],
            ]);
        }
    }

    /**
     * @param array<array<mixed>> $configs
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $loader = new YamlFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->load('services.yaml');
    }

    public function getAlias(): string
    {
        return self::ALIAS;
    }
}
