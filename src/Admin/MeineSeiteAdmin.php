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
use Sulu\Bundle\AdminBundle\Admin\View\FormViewBuilderInterface;
use Sulu\Bundle\AdminBundle\Admin\View\PreviewFormViewBuilder;
use Sulu\Bundle\AdminBundle\Admin\View\PreviewFormViewBuilderInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ViewCollection;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Content\Infrastructure\Sulu\Admin\ContentViewBuilderFactoryInterface;
use Sulu\Page\Domain\Model\PageInterface;
use Symfony\Bundle\SecurityBundle\Security;
use WSC\SuluClickLocal\Service\MemberAccountResolver;

/**
 * "Meine Seite": the member edits the own page in a reduced admin. Sulu's page tabs are reused, but with an own
 * security context instead of the right on the whole webspace (that would open every page), and bound to the one
 * page of the logged-in member. The page API itself checks the object entry of the member's role, so another page
 * is not reachable even with a manipulated address.
 *
 * Only content, SEO and excerpt are offered: no page tree, no template change, no delete, no unpublish.
 */
final class MeineSeiteAdmin extends Admin
{
    public const EXCERPT_FORM_KEY = 'wsc_clicklocal_meine_seite_excerpt';

    public const SECURITY_CONTEXT = 'wsc.clicklocal.meine_seite';

    public const VIEW = 'wsc_clicklocal.meine_seite';

    public function __construct(
        private readonly ViewBuilderFactoryInterface $viewBuilderFactory,
        private readonly ContentViewBuilderFactoryInterface $contentViewBuilderFactory,
        private readonly SecurityCheckerInterface $securityChecker,
        private readonly Security $security,
        private readonly MemberAccountResolver $members,
        private readonly HandbookLinks $handbook,
        private readonly string $webspaceKey,
        private readonly string $locale,
    ) {
    }

    public function configureNavigationItems(NavigationItemCollection $navigationItemCollection): void
    {
        if (null === $this->ownPageUuid()) {
            return;
        }

        $item = new NavigationItem('wsc_clicklocal.meine_seite');
        $item->setPosition(20);
        $item->setIcon('su-document');
        $item->setView(self::VIEW);
        $navigationItemCollection->add($item);
    }

    public function configureViews(ViewCollection $viewCollection): void
    {
        $uuid = $this->ownPageUuid();
        if (null === $uuid) {
            return;
        }

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(self::VIEW, '/meine-seite/:webspace/:locale/:id', 'sulu_page.page_tabs')
                ->setAttributeDefault('webspace', $this->webspaceKey)
                ->setAttributeDefault('locale', $this->locale)
                ->setAttributeDefault('id', $uuid)
                ->setOption('resourceKey', PageInterface::RESOURCE_KEY),
        );

        // Saving and publishing only: no type switch, delete, copy or "unpublish" for members
        $toolbarActions = \array_intersect_key(
            $this->contentViewBuilderFactory->getDefaultToolbarActions(PageInterface::class),
            ['save' => true],
        );
        if (null !== $handbook = $this->handbook->action(HandbookLinks::PAGE)) {
            $toolbarActions['wsc_clicklocal_handbook'] = $handbook;
        }

        $allowedTabs = [self::VIEW . '.content', self::VIEW . '.seo', self::VIEW . '.excerpt'];
        foreach ($this->contentViewBuilderFactory->createViews(PageInterface::class, self::VIEW, null, self::SECURITY_CONTEXT, $toolbarActions) as $viewBuilder) {
            if (!\in_array($viewBuilder->getName(), $allowedTabs, true)) {
                continue;
            }

            if ($viewBuilder instanceof PreviewFormViewBuilder) {
                $viewBuilder
                    ->disablePreviewWebspaceChooser()
                    ->addRouterAttributesToFormRequest(['webspace'])
                    ->addRouterAttributesToFormMetadata(['webspace']);
            }

            // The industries are changed in "Meine Organisation" only: the excerpt tab of members has them locked (issue #135)
            if (self::VIEW . '.excerpt' === $viewBuilder->getName() && ($viewBuilder instanceof FormViewBuilderInterface || $viewBuilder instanceof PreviewFormViewBuilderInterface)) {
                $viewBuilder->setFormKey(self::EXCERPT_FORM_KEY);
            }

            $viewCollection->add($viewBuilder);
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
                    self::SECURITY_CONTEXT => [PermissionTypes::VIEW, PermissionTypes::EDIT, PermissionTypes::LIVE],
                ],
            ],
        ];
    }

    private function ownPageUuid(): ?string
    {
        if (!$this->securityChecker->hasPermission(self::SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            return null;
        }

        $user = $this->security->getUser();
        $mitglied = $user instanceof User ? $this->members->findMitglied($user) : null;

        return null !== $mitglied && $mitglied->isActive() ? $mitglied->getPageUuid() : null;
    }
}
