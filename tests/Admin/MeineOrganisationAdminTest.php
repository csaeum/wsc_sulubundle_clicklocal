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
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Yaml\Yaml;
use WSC\SuluClickLocal\Admin\HandbookLinks;
use WSC\SuluClickLocal\Admin\MeineOrganisationAdmin;

/**
 * Every member needs their own form id on "Meine Organisation" (issue #93): Sulu shows "form in use by ..." to all
 * users on the same resource key and id.
 */
final class MeineOrganisationAdminTest extends TestCase
{
    public function testEveryUserGetsTheirOwnId(): void
    {
        $this->assertSame('mein-5', $this->admin($this->userWithId(5))->resourceId());
        $this->assertSame('mein-9', $this->admin($this->userWithId(9))->resourceId());
    }

    public function testWithoutSuluUserTheFixedIdIsUsed(): void
    {
        $this->assertSame('mein', $this->admin(new InMemoryUser('x', null))->resourceId());
        $this->assertSame('mein', $this->admin(null)->resourceId());
    }

    public function testRouteAcceptsOnlyTheOwnIdPatterns(): void
    {
        $routes = Yaml::parseFile(\dirname(__DIR__, 2) . '/src/Resources/config/routing_admin_api.yaml');
        foreach (['wsc_clicklocal.get_meine_organisation', 'wsc_clicklocal.put_meine_organisation'] as $name) {
            $pattern = '#^' . $routes[$name]['requirements']['id'] . '$#';
            foreach (['mein', 'mein-5', 'mein-123'] as $ok) {
                $this->assertSame(1, \preg_match($pattern, $ok), $name . ' ' . $ok);
            }
            foreach (['', 'other', 'mein-', 'mein-x', 'mein-5-6', '5'] as $bad) {
                $this->assertSame(0, \preg_match($pattern, $bad), $name . ' ' . $bad);
            }
        }
    }

    private function admin(?UserInterface $user): MeineOrganisationAdmin
    {
        $storage = new TokenStorage();
        if (null !== $user) {
            $storage->setToken(new UsernamePasswordToken($user, 'admin', []));
        }

        return new MeineOrganisationAdmin(
            $this->createStub(ViewBuilderFactoryInterface::class),
            $this->createStub(SecurityCheckerInterface::class),
            $storage,
            new HandbookLinks('https://doku.example.org/de'),
        );
    }

    private function userWithId(int $id): UserInterface
    {
        // Like a Sulu user: a Symfony user with getId()
        return new class ($id) implements UserInterface {
            public function __construct(private readonly int $id)
            {
            }

            public function getId(): int
            {
                return $this->id;
            }

            public function getRoles(): array
            {
                return [];
            }

            public function eraseCredentials(): void
            {
            }

            public function getUserIdentifier(): string
            {
                return 'member';
            }
        };
    }
}
