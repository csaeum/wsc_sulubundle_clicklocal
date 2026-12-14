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

namespace WSC\SuluSchaufenster\Admin;

use Sulu\Bundle\AdminBundle\Admin\Admin;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItem;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItemCollection;
use Sulu\Bundle\AdminBundle\Admin\View\ToolbarAction;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ViewCollection;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;

/**
 * The form "Meine Organisation" of the reduced member admin: the member edits the master data of the own
 * organisation. Members get the security context, the data itself is always loaded for the logged-in user.
 */
final class MeineOrganisationAdmin extends Admin
{
    public const SECURITY_CONTEXT = 'wsc.schaufenster.meine_organisation';

    public const RESOURCE_KEY = 'wsc_schaufenster_meine_organisation';

    public const VIEW = 'wsc_schaufenster.meine_organisation';

    public function __construct(
        private readonly ViewBuilderFactoryInterface $viewBuilderFactory,
        private readonly SecurityCheckerInterface $securityChecker,
    ) {
    }

    public function configureNavigationItems(NavigationItemCollection $navigationItemCollection): void
    {
        if (!$this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            return;
        }

        $item = new NavigationItem('wsc_schaufenster.meine_organisation');
        $item->setPosition(10);
        $item->setIcon('su-house');
        $item->setView(self::VIEW);
        $navigationItemCollection->add($item);
    }

    public function configureViews(ViewCollection $viewCollection): void
    {
        if (!$this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            return;
        }

        $actions = [];
        if ($this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::EDIT)) {
            $actions[] = new ToolbarAction('sulu_admin.save');
        }

        $viewCollection->add(
            $this->viewBuilderFactory->createResourceTabViewBuilder(self::VIEW, '/meine-organisation/:id')
                ->setResourceKey(self::RESOURCE_KEY)
                ->setTitleProperty('name')
                ->setAttributeDefault('id', 'mein'),
        );
        $viewCollection->add(
            $this->viewBuilderFactory->createFormViewBuilder(self::VIEW . '.details', '/details')
                ->setResourceKey(self::RESOURCE_KEY)
                ->setFormKey('wsc_schaufenster_meine_organisation')
                ->setTabTitle('sulu_admin.details')
                ->addToolbarActions($actions)
                ->setParent(self::VIEW),
        );
    }

    /**
     * @return array<string, array<string, array<string, list<string>>>>
     */
    public function getSecurityContexts(): array
    {
        return [
            self::SULU_ADMIN_SECURITY_SYSTEM => [
                'Schaufenster' => [
                    self::SECURITY_CONTEXT => [PermissionTypes::VIEW, PermissionTypes::EDIT],
                ],
            ],
        ];
    }
}
