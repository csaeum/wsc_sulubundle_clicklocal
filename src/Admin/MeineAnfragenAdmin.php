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

namespace WSC\SuluClickLocal\Admin;

use Sulu\Bundle\AdminBundle\Admin\Admin;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItem;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItemCollection;
use Sulu\Bundle\AdminBundle\Admin\View\ToolbarAction;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ViewCollection;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;

/**
 * "Meine Anfragen" of the reduced member admin: the messages sent through the contact form of the own page.
 * Members may look at them and delete them (they are personal data of visitors). Admins read all entries in
 * the form bundle's own view.
 */
final class MeineAnfragenAdmin extends Admin
{
    public const SECURITY_CONTEXT = 'wsc.clicklocal.meine_anfragen';

    public const RESOURCE_KEY = 'wsc_clicklocal_meine_anfragen';

    public const VIEW = 'wsc_clicklocal.meine_anfragen';

    public function __construct(
        private readonly ViewBuilderFactoryInterface $viewBuilderFactory,
        private readonly SecurityCheckerInterface $securityChecker,
        private readonly HandbookLinks $handbook,
    ) {
    }

    public function configureNavigationItems(NavigationItemCollection $navigationItemCollection): void
    {
        if (!$this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            return;
        }

        $item = new NavigationItem('wsc_clicklocal.meine_anfragen');
        $item->setPosition(12);
        $item->setIcon('su-envelope');
        $item->setView(self::VIEW);
        $navigationItemCollection->add($item);
    }

    public function configureViews(ViewCollection $viewCollection): void
    {
        if (!$this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            return;
        }

        $actions = [];
        if ($this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::DELETE)) {
            $actions[] = new ToolbarAction('sulu_admin.delete');
        }
        if (null !== $handbook = $this->handbook->action(HandbookLinks::REQUESTS)) {
            $actions[] = $handbook;
        }

        $viewCollection->add(
            $this->viewBuilderFactory->createListViewBuilder(self::VIEW, '/meine-anfragen')
                ->setResourceKey(self::RESOURCE_KEY)
                ->setListKey(self::RESOURCE_KEY)
                ->setTitle('wsc_clicklocal.meine_anfragen')
                ->addListAdapters(['table'])
                ->addToolbarActions($actions),
        );
    }

    /**
     * @return array<string, array<string, array<string, list<string>>>>
     */
    public function getSecurityContexts(): array
    {
        return [
            self::SULU_ADMIN_SECURITY_SYSTEM => [
                'ClickLocal' => [
                    self::SECURITY_CONTEXT => [PermissionTypes::VIEW, PermissionTypes::DELETE],
                ],
            ],
        ];
    }
}
