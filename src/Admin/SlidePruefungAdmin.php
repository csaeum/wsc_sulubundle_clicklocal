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
use Symfony\Contracts\Translation\TranslatorInterface;
use WSC\SuluClickLocal\Service\OpenReviews;

/**
 * "Slides prüfen": the admin's review of the slides of all members (issues #22, #23): list with the ones in review
 * first, and a form to approve, reject with a reason or block. There is no "add": a slide belongs to a member.
 */
final class SlidePruefungAdmin extends Admin
{
    public const SECURITY_CONTEXT = 'wsc.clicklocal.slides_pruefen';

    public const RESOURCE_KEY = 'wsc_clicklocal_slides_pruefen';

    public const LIST_VIEW = 'wsc_clicklocal.slides_pruefen.list';

    public const EDIT_FORM_VIEW = 'wsc_clicklocal.slides_pruefen.edit_form';

    public function __construct(
        private readonly ViewBuilderFactoryInterface $viewBuilderFactory,
        private readonly SecurityCheckerInterface $securityChecker,
        private readonly OpenReviews $openReviews,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function configureNavigationItems(NavigationItemCollection $navigationItemCollection): void
    {
        if (!$this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            return;
        }

        $item = new NavigationItem('wsc_clicklocal.slides_pruefen');
        $item->setPosition(40);
        $item->setIcon('su-check');
        $item->setView(self::LIST_VIEW);
        // The label is shown as it is when no translation exists: the number of open items goes behind the name
        $open = $this->openReviews->slides();
        if ($open > 0) {
            $item->setLabel($this->translator->trans('wsc_clicklocal.slides_pruefen', [], 'admin') . ' (' . $open . ')');
        }
        ClickLocalNavigation::add($navigationItemCollection, $item);
    }

    public function configureViews(ViewCollection $viewCollection): void
    {
        if (!$this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            return;
        }

        $formActions = [];
        $listActions = [];
        if ($this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::EDIT)) {
            $formActions[] = new ToolbarAction('sulu_admin.save');
        }

        $viewCollection->add(
            $this->viewBuilderFactory->createListViewBuilder(self::LIST_VIEW, '/slides-pruefen')
                ->setResourceKey(self::RESOURCE_KEY)
                ->setListKey(self::RESOURCE_KEY)
                ->setTitle('wsc_clicklocal.slides_pruefen')
                ->addListAdapters(['table'])
                ->setEditView(self::EDIT_FORM_VIEW)
                ->addToolbarActions($listActions),
        );
        $viewCollection->add(
            $this->viewBuilderFactory->createResourceTabViewBuilder(self::EDIT_FORM_VIEW, '/slides-pruefen/:id')
                ->setResourceKey(self::RESOURCE_KEY)
                ->setBackView(self::LIST_VIEW)
                ->setTitleProperty('title'),
        );
        $viewCollection->add(
            $this->viewBuilderFactory->createFormViewBuilder(self::EDIT_FORM_VIEW . '.details', '/details')
                ->setResourceKey(self::RESOURCE_KEY)
                ->setFormKey('wsc_clicklocal_slide_pruefung_details')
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
                'ClickLocal' => [
                    self::SECURITY_CONTEXT => [
                        PermissionTypes::VIEW,
                        PermissionTypes::EDIT,
                    ],
                ],
            ],
        ];
    }
}
