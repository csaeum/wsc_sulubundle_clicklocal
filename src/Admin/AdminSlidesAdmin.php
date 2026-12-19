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
 * "Admin-Slides": the slides of the community itself (Christmas market, sponsors, own advertising), which belong to
 * no member. Only users with this right see and edit them, members never do (issue #42).
 */
final class AdminSlidesAdmin extends Admin
{
    public const SECURITY_CONTEXT = 'wsc.schaufenster.admin_slides';

    public const RESOURCE_KEY = 'wsc_schaufenster_admin_slides';

    public const LIST_VIEW = 'wsc_schaufenster.admin_slides.list';

    public const ADD_FORM_VIEW = 'wsc_schaufenster.admin_slides.add_form';

    public const EDIT_FORM_VIEW = 'wsc_schaufenster.admin_slides.edit_form';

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

        $item = new NavigationItem('wsc_schaufenster.admin_slides');
        $item->setPosition(30);
        $item->setIcon('su-image');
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
        if ($this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::DELETE)) {
            $formActions[] = new ToolbarAction('sulu_admin.delete');
            $listActions[] = new ToolbarAction('sulu_admin.delete');
        }

        $viewCollection->add(
            $this->viewBuilderFactory->createListViewBuilder(self::LIST_VIEW, '/admin-slides')
                ->setResourceKey(self::RESOURCE_KEY)
                ->setListKey(self::RESOURCE_KEY)
                ->setTitle('wsc_schaufenster.admin_slides')
                ->addListAdapters(['table'])
                ->setAddView(self::ADD_FORM_VIEW)
                ->setEditView(self::EDIT_FORM_VIEW)
                ->addToolbarActions($listActions),
        );
        $viewCollection->add(
            $this->viewBuilderFactory->createResourceTabViewBuilder(self::ADD_FORM_VIEW, '/admin-slides/add')
                ->setResourceKey(self::RESOURCE_KEY)
                ->setBackView(self::LIST_VIEW),
        );
        $viewCollection->add(
            $this->viewBuilderFactory->createFormViewBuilder(self::ADD_FORM_VIEW . '.details', '/details')
                ->setResourceKey(self::RESOURCE_KEY)
                ->setFormKey('wsc_schaufenster_admin_slide_details')
                ->setTabTitle('sulu_admin.details')
                ->setEditView(self::EDIT_FORM_VIEW)
                ->addToolbarActions($formActions)
                ->setParent(self::ADD_FORM_VIEW),
        );
        $viewCollection->add(
            $this->viewBuilderFactory->createResourceTabViewBuilder(self::EDIT_FORM_VIEW, '/admin-slides/:id')
                ->setResourceKey(self::RESOURCE_KEY)
                ->setBackView(self::LIST_VIEW)
                ->setTitleProperty('title'),
        );
        $viewCollection->add(
            $this->viewBuilderFactory->createFormViewBuilder(self::EDIT_FORM_VIEW . '.details', '/details')
                ->setResourceKey(self::RESOURCE_KEY)
                ->setFormKey('wsc_schaufenster_admin_slide_details')
                ->setTabTitle('sulu_admin.details')
                ->addToolbarActions($formActions)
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
