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
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * The form "Meine Organisation" of the reduced member admin: the member edits the master data of the own
 * organisation. Members get the security context, the data itself is always loaded for the logged-in user.
 */
final class MeineOrganisationAdmin extends Admin
{
    public const SECURITY_CONTEXT = 'wsc.clicklocal.meine_organisation';

    public const RESOURCE_KEY = 'wsc_clicklocal_meine_organisation';

    public const VIEW = 'wsc_clicklocal.meine_organisation';

    public function __construct(
        private readonly ViewBuilderFactoryInterface $viewBuilderFactory,
        private readonly SecurityCheckerInterface $securityChecker,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly HandbookLinks $handbook,
    ) {
    }

    public function configureNavigationItems(NavigationItemCollection $navigationItemCollection): void
    {
        if (!$this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            return;
        }

        $item = new NavigationItem('wsc_clicklocal.meine_organisation');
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
        if (null !== $handbook = $this->handbook->action(HandbookLinks::ORGANISATION)) {
            $actions[] = $handbook;
        }

        $viewCollection->add(
            $this->viewBuilderFactory->createResourceTabViewBuilder(self::VIEW, '/meine-organisation/:id')
                ->setResourceKey(self::RESOURCE_KEY)
                ->setTitleProperty('name')
                ->setAttributeDefault('id', $this->resourceId()),
        );
        $viewCollection->add(
            $this->viewBuilderFactory->createFormViewBuilder(self::VIEW . '.details', '/details')
                ->setResourceKey(self::RESOURCE_KEY)
                ->setFormKey('wsc_clicklocal_meine_organisation')
                ->setTabTitle('sulu_admin.details')
                ->addToolbarActions($actions)
                ->setParent(self::VIEW),
        );
    }

    /**
     * Id of the one profile of the logged in user, "mein-<user id>".
     *
     * The id is only a placeholder for the form (the controller never reads it, every request is answered for the
     * logged in member). Sulu's collaboration feature ("form in use by ...") groups users by resource key and id, so a
     * shared id would show every member who else has "Meine Organisation" open. With the user id in it, each user
     * is alone on the form.
     */
    public function resourceId(): string
    {
        $user = $this->tokenStorage->getToken()?->getUser();
        $userId = \is_object($user) && \method_exists($user, 'getId') ? $user->getId() : null;

        return \is_int($userId) ? 'mein-' . $userId : 'mein';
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
                ],
            ],
        ];
    }
}
