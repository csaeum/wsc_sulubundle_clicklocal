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
 * "ClickLocal" under Settings: the general values of the installation (quotas, retention, time check) and, in a second tab, the texts and the brand of the mails.
 */
final class EinstellungenAdmin extends Admin
{
    public const SECURITY_CONTEXT = 'wsc.clicklocal.einstellungen';

    /**
     * Mail texts and brand of the mails: an own right, so not every admin who sets the quotas can change the mails.
     */
    public const MAIL_SECURITY_CONTEXT = 'wsc.clicklocal.mail_texte';

    public const RESOURCE_KEY = 'wsc_clicklocal_einstellungen';

    public const VIEW = 'wsc_clicklocal.einstellungen';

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

        $item = new NavigationItem('wsc_clicklocal.einstellungen');
        $item->setPosition(70);
        $item->setView(self::VIEW);
        ClickLocalNavigation::add($navigationItemCollection, $item);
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
            $this->viewBuilderFactory->createResourceTabViewBuilder(self::VIEW, '/clicklocal-einstellungen/:id')
                ->setResourceKey(self::RESOURCE_KEY)
                ->setAttributeDefault('id', 'allgemein'),
        );
        $viewCollection->add(
            $this->viewBuilderFactory->createFormViewBuilder(self::VIEW . '.details', '/details')
                ->setResourceKey(self::RESOURCE_KEY)
                ->setFormKey('wsc_clicklocal_einstellungen')
                ->setTabTitle('sulu_admin.details')
                ->addToolbarActions($actions)
                ->setParent(self::VIEW),
        );

        if ($this->securityChecker->hasPermission(self::MAIL_SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            $mailActions = [];
            if ($this->securityChecker->hasPermission(self::MAIL_SECURITY_CONTEXT, PermissionTypes::EDIT)) {
                $mailActions[] = new ToolbarAction('sulu_admin.save');
            }
            $viewCollection->add(
                $this->viewBuilderFactory->createFormViewBuilder(self::VIEW . '.mails', '/mails')
                    ->setResourceKey(self::RESOURCE_KEY)
                    ->setFormKey('wsc_clicklocal_einstellungen_mails')
                    ->setTabTitle('wsc_clicklocal.einstellungen.mails')
                    ->addToolbarActions($mailActions)
                    ->setParent(self::VIEW),
            );
        }
    }

    /**
     * @return array<string, array<string, array<string, list<string>>>>
     */
    public function getSecurityContexts(): array
    {
        return [
            self::SULU_ADMIN_SECURITY_SYSTEM => [
                'ClickLocal' => [
                    self::SECURITY_CONTEXT => [PermissionTypes::VIEW, PermissionTypes::EDIT],
                    self::MAIL_SECURITY_CONTEXT => [PermissionTypes::VIEW, PermissionTypes::EDIT],
                ],
            ],
        ];
    }
}
