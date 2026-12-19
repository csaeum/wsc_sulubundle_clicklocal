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
use WSC\SuluSchaufenster\Entity\Mitglied;

/**
 * Member list and form in the Sulu admin. Only admins get the security context, members never see this view
 * (they get the reduced admin, see docs/entwurf-mitglieder.md).
 */
final class MitgliedAdmin extends Admin
{
    public const SECURITY_CONTEXT = 'wsc.schaufenster.mitglieder';

    public const LIST_VIEW = 'wsc_schaufenster.mitglieder.list';

    public const ADD_FORM_VIEW = 'wsc_schaufenster.mitglieder.add_form';

    public const EDIT_FORM_VIEW = 'wsc_schaufenster.mitglieder.edit_form';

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

        $item = new NavigationItem('wsc_schaufenster.mitglieder');
        $item->setPosition(10);
        $item->setIcon('su-user');
        $item->setView(self::LIST_VIEW);
        ClickLocalNavigation::add($navigationItemCollection, $item);
    }

    public function configureViews(ViewCollection $viewCollection): void
    {
        if (!$this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            return;
        }

        $formActions = [];
        $listActions = [];
        if ($this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::ADD)) {
            $listActions[] = new ToolbarAction('sulu_admin.add');
        }
        if ($this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::EDIT)) {
            $formActions[] = new ToolbarAction('sulu_admin.save');
        }
        $editActions = $formActions;
        if ($this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::EDIT)) {
            // A save with action=invite: the controller only sends the invitation again
            $editActions[] = new ToolbarAction('sulu_admin.save', [
                'label' => 'wsc_schaufenster.send_invitation',
                'options' => ['action' => 'invite'],
            ]);
        }
        if ($this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::DELETE)) {
            $formActions[] = new ToolbarAction('sulu_admin.delete');
            $listActions[] = new ToolbarAction('sulu_admin.delete');
        }

        $viewCollection->add(
            $this->viewBuilderFactory->createListViewBuilder(self::LIST_VIEW, '/mitglieder')
                ->setResourceKey(Mitglied::RESOURCE_KEY)
                ->setListKey('wsc_schaufenster_mitglieder')
                ->setTitle('wsc_schaufenster.mitglieder')
                ->addListAdapters(['table'])
                ->setAddView(self::ADD_FORM_VIEW)
                ->setEditView(self::EDIT_FORM_VIEW)
                ->addToolbarActions($listActions),
        );
        $viewCollection->add(
            $this->viewBuilderFactory->createResourceTabViewBuilder(self::ADD_FORM_VIEW, '/mitglieder/add')
                ->setResourceKey(Mitglied::RESOURCE_KEY)
                ->setBackView(self::LIST_VIEW),
        );
        $viewCollection->add(
            $this->viewBuilderFactory->createFormViewBuilder(self::ADD_FORM_VIEW . '.details', '/details')
                ->setResourceKey(Mitglied::RESOURCE_KEY)
                ->setFormKey('wsc_schaufenster_mitglied_details')
                ->setTabTitle('sulu_admin.details')
                ->setEditView(self::EDIT_FORM_VIEW)
                ->addToolbarActions($formActions)
                ->setParent(self::ADD_FORM_VIEW),
        );
        $viewCollection->add(
            $this->viewBuilderFactory->createResourceTabViewBuilder(self::EDIT_FORM_VIEW, '/mitglieder/:id')
                ->setResourceKey(Mitglied::RESOURCE_KEY)
                ->setBackView(self::LIST_VIEW)
                ->setTitleProperty('accountName'),
        );
        $viewCollection->add(
            $this->viewBuilderFactory->createFormViewBuilder(self::EDIT_FORM_VIEW . '.details', '/details')
                ->setResourceKey(Mitglied::RESOURCE_KEY)
                ->setFormKey('wsc_schaufenster_mitglied_details')
                ->setTabTitle('sulu_admin.details')
                ->addToolbarActions($editActions)
                ->setParent(self::EDIT_FORM_VIEW),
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
                        PermissionTypes::ADD,
                        PermissionTypes::EDIT,
                        PermissionTypes::DELETE,
                    ],
                ],
            ],
        ];
    }
}
