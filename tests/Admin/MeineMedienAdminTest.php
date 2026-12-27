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

namespace WSC\SuluClickLocal\Tests\Admin;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItemCollection;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactory;
use Sulu\Bundle\AdminBundle\Admin\View\ViewCollection;
use Sulu\Bundle\MediaBundle\Admin\MediaAdmin;
use Sulu\Component\Localization\Manager\LocalizationManagerInterface;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use WSC\SuluClickLocal\Admin\HandbookLinks;
use WSC\SuluClickLocal\Admin\MeineMedienAdmin;

/**
 * The media menu of members must exist only for users with the right "Meine Medien" and without the general media
 * right, otherwise Sulu's own media views would be registered twice (same view names).
 */
final class MeineMedienAdminTest extends TestCase
{
    public function testMemberGetsMenuAndSulusMediaViews(): void
    {
        $admin = $this->admin(['meine' => true, 'general' => false]);

        $navigation = new NavigationItemCollection();
        $admin->configureNavigationItems($navigation);
        $views = new ViewCollection();
        $admin->configureViews($views);

        $this->assertTrue($navigation->has('wsc_clicklocal.meine_medien'));
        $this->assertSame(MediaAdmin::MEDIA_OVERVIEW_VIEW, $navigation->get('wsc_clicklocal.meine_medien')->getView());
        foreach ([MediaAdmin::MEDIA_OVERVIEW_VIEW, MediaAdmin::EDIT_FORM_VIEW, MediaAdmin::EDIT_FORM_DETAILS_VIEW, MediaAdmin::EDIT_FORM_FORMATS_VIEW] as $name) {
            $this->assertTrue($views->has($name), $name);
        }
    }

    public function testTheDetailFormOfAMediumHasTheManualButton(): void
    {
        $views = new ViewCollection();
        $this->admin(['meine' => true, 'general' => false])->configureViews($views);

        $actions = $views->get(MediaAdmin::EDIT_FORM_DETAILS_VIEW)->getView()->getOption('toolbarActions');
        $handbook = \array_values(\array_filter($actions, static fn ($action): bool => HandbookLinks::ACTION === $action->getType()));

        $this->assertCount(1, $handbook);
        $this->assertSame('https://doku.example.org/de/mitglieder/meine-seite#bilder', $handbook[0]->getOptions()['url']);
    }

    public function testAdminWithGeneralMediaRightGetsNothingFromThisClass(): void
    {
        $admin = $this->admin(['meine' => true, 'general' => true]);

        $navigation = new NavigationItemCollection();
        $admin->configureNavigationItems($navigation);
        $views = new ViewCollection();
        $admin->configureViews($views);

        $this->assertFalse($navigation->has('wsc_clicklocal.meine_medien'));
        $this->assertSame([], $views->all());
    }

    public function testWithoutTheRightNothingIsRegistered(): void
    {
        $admin = $this->admin(['meine' => false, 'general' => false]);

        $navigation = new NavigationItemCollection();
        $admin->configureNavigationItems($navigation);
        $views = new ViewCollection();
        $admin->configureViews($views);

        $this->assertFalse($navigation->has('wsc_clicklocal.meine_medien'));
        $this->assertSame([], $views->all());
    }

    public function testRightsOfAMemberRoleHaveNoGeneralMediaRight(): void
    {
        // A general right on "sulu.media.collections" would open all folders without their own access entries
        $contexts = \array_keys(MeineMedienAdmin::MEMBER_RIGHTS);
        \sort($contexts);

        $this->assertSame(['sulu.settings.tags', MeineMedienAdmin::SECURITY_CONTEXT], $contexts);
    }

    /**
     * @param array{meine: bool, general: bool} $rights
     */
    private function admin(array $rights): MeineMedienAdmin
    {
        $checker = $this->createStub(SecurityCheckerInterface::class);
        $checker->method('hasPermission')->willReturnCallback(
            static fn (string $context, string $permission): bool => match (true) {
                MeineMedienAdmin::SECURITY_CONTEXT === $context => $rights['meine'],
                MediaAdmin::SECURITY_CONTEXT === $context => $rights['general'],
                default => false,
            },
        );
        $localizations = $this->createStub(LocalizationManagerInterface::class);
        $localizations->method('getLocales')->willReturn(['de']);

        return new MeineMedienAdmin(new ViewBuilderFactory(), $checker, $localizations, new HandbookLinks('https://doku.example.org/de'));
    }
}
