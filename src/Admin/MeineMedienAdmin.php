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
use Sulu\Bundle\MediaBundle\Admin\MediaAdmin;
use Sulu\Bundle\MediaBundle\Entity\MediaInterface;
use Sulu\Component\Localization\Manager\LocalizationManagerInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;

/**
 * "Medien" for members: the media overview of Sulu, limited to the own folder tree.
 *
 * Sulu shows its media menu only to users with a right on all media (context "sulu.media.collections"). A member must
 * not get that right: folders without their own access entries fall back to it, so a member could reach the media of
 * the admins. Instead this class registers Sulu's media views under Sulu's own view names (the overview hard-codes
 * them) for users that have the right "Meine Medien" but not the general media right. Which folders and files are
 * reachable is still decided by the access entries of the folders and by MemberMediaRootListener.
 */
final class MeineMedienAdmin extends Admin
{
    public const SECURITY_CONTEXT = 'wsc.clicklocal.meine_medien';

    /**
     * What the role of a member needs for the media menu: the own right, and read access to the tag list because the
     * media form has a tag field (without it the field shows an error).
     */
    public const MEMBER_RIGHTS = [
        self::SECURITY_CONTEXT => [PermissionTypes::VIEW, PermissionTypes::ADD, PermissionTypes::EDIT, PermissionTypes::DELETE],
        'sulu.settings.tags' => [PermissionTypes::VIEW],
    ];

    public function __construct(
        private readonly ViewBuilderFactoryInterface $viewBuilderFactory,
        private readonly SecurityCheckerInterface $securityChecker,
        private readonly LocalizationManagerInterface $localizationManager,
        private readonly HandbookLinks $handbook,
    ) {
    }

    public function configureNavigationItems(NavigationItemCollection $navigationItemCollection): void
    {
        if (!$this->isMemberView()) {
            return;
        }

        $item = new NavigationItem('wsc_clicklocal.meine_medien');
        $item->setPosition(15);
        $item->setIcon('su-image');
        $item->setView(MediaAdmin::MEDIA_OVERVIEW_VIEW);
        $item->addChildView(MediaAdmin::EDIT_FORM_VIEW);
        $item->addChildView(MediaAdmin::EDIT_FORM_DETAILS_VIEW);
        $item->addChildView(MediaAdmin::EDIT_FORM_FORMATS_VIEW);
        $navigationItemCollection->add($item);
    }

    public function configureViews(ViewCollection $viewCollection): void
    {
        if (!$this->isMemberView()) {
            return;
        }

        $locales = $this->localizationManager->getLocales();
        $toolbarActions = [];
        if ($this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::EDIT)) {
            $toolbarActions[] = new ToolbarAction('sulu_admin.save', [
                'visible_condition' => '(_permissions && _permissions.edit)',
            ]);
        }
        if ($this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::DELETE)) {
            $toolbarActions[] = new ToolbarAction('sulu_admin.delete', [
                'visible_condition' => '(!_permissions || _permissions.delete)',
            ]);
        }
        if (null !== $handbook = $this->handbook->action(HandbookLinks::MEDIA)) {
            $toolbarActions[] = $handbook;
        }

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(MediaAdmin::MEDIA_OVERVIEW_VIEW, '/collections/:locale/:id?', 'sulu_media.overview')
                ->setOption('locales', $locales)
                ->setOption('permissions', [
                    'add' => $this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::ADD),
                    'delete' => $this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::DELETE),
                    'edit' => $this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::EDIT),
                ])
                ->setAttributeDefault('locale', $locales[0]),
        );
        $viewCollection->add(
            $this->viewBuilderFactory
                ->createResourceTabViewBuilder(MediaAdmin::EDIT_FORM_VIEW, '/media/:locale/:id')
                ->setResourceKey(MediaInterface::RESOURCE_KEY)
                ->addLocales($locales)
                ->setTitleProperty('title')
                ->setBackView(MediaAdmin::MEDIA_OVERVIEW_VIEW),
        );
        $viewCollection->add(
            $this->viewBuilderFactory
                ->createFormViewBuilder(MediaAdmin::EDIT_FORM_DETAILS_VIEW, '/details')
                ->setResourceKey(MediaInterface::RESOURCE_KEY)
                ->setFormKey('media_details')
                ->setTabTitle('sulu_media.information_taxonomy')
                ->addToolbarActions($toolbarActions)
                ->setParent(MediaAdmin::EDIT_FORM_VIEW),
        );
        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(MediaAdmin::EDIT_FORM_FORMATS_VIEW, '/formats', 'sulu_media.formats')
                ->setOption('tabTitle', 'sulu_media.formats')
                ->setParent(MediaAdmin::EDIT_FORM_VIEW),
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
                        PermissionTypes::ADD,
                        PermissionTypes::EDIT,
                        PermissionTypes::DELETE,
                    ],
                ],
            ],
        ];
    }

    /**
     * Only for users with the right "Meine Medien" who have no general media right: Sulu's own media views exist for
     * everyone else, and the same view names must not be registered twice.
     */
    private function isMemberView(): bool
    {
        return $this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::VIEW)
            && !$this->securityChecker->hasPermission(MediaAdmin::SECURITY_CONTEXT, PermissionTypes::EDIT);
    }
}
