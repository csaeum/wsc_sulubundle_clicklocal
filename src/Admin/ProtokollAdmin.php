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
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ViewCollection;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;

/**
 * "Protokoll": the read-only log of approvals, rejections and blocks (issue #43), newest first. Only for users
 * with this right, nothing can be changed here.
 */
final class ProtokollAdmin extends Admin
{
    public const SECURITY_CONTEXT = 'wsc.schaufenster.protokoll';

    public const RESOURCE_KEY = 'wsc_schaufenster_protokoll';

    public const LIST_VIEW = 'wsc_schaufenster.protokoll.list';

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

        $item = new NavigationItem('wsc_schaufenster.protokoll');
        $item->setPosition(60);
        $item->setIcon('su-clock');
        $item->setView(self::LIST_VIEW);
        ClickLocalNavigation::add($navigationItemCollection, $item);
    }

    public function configureViews(ViewCollection $viewCollection): void
    {
        if (!$this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            return;
        }

        $viewCollection->add(
            $this->viewBuilderFactory->createListViewBuilder(self::LIST_VIEW, '/protokoll')
                ->setResourceKey(self::RESOURCE_KEY)
                ->setListKey(self::RESOURCE_KEY)
                ->setTitle('wsc_schaufenster.protokoll')
                ->addListAdapters(['table'])
                ->addToolbarActions([]),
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
                    self::SECURITY_CONTEXT => [
                        PermissionTypes::VIEW,
                    ],
                ],
            ],
        ];
    }
}
