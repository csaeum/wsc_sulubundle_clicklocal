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

namespace WSC\SuluSchaufenster\Tests\Service;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use WSC\SuluSchaufenster\Service\AdminAwareUrlGenerator;

final class AdminAwareUrlGeneratorTest extends TestCase
{
    public function testAdminRouteIsPassedThroughWhenItExists(): void
    {
        $router = $this->createMock(UrlGeneratorInterface::class);
        $router->expects(self::once())->method('generate')->with('sulu_admin', [], UrlGeneratorInterface::ABSOLUTE_URL)->willReturn('https://x.de/admin/');

        self::assertSame('https://x.de/admin/', (new AdminAwareUrlGenerator($router))->generate('sulu_admin', [], UrlGeneratorInterface::ABSOLUTE_URL));
    }

    public function testAdminLinkIsBuiltFromTheRequestHostInTheWebsiteKernel(): void
    {
        $router = $this->routerWithoutAdminRoute(new RequestContext('', 'GET', 'clicklocal.example.org', 'https'));

        self::assertSame('https://clicklocal.example.org/admin/', (new AdminAwareUrlGenerator($router))->generate('sulu_admin', [], UrlGeneratorInterface::ABSOLUTE_URL));
    }

    public function testAnOddPortIsKept(): void
    {
        $router = $this->routerWithoutAdminRoute(new RequestContext('', 'GET', 'localhost', 'http', 8080));

        self::assertSame('http://localhost:8080/admin/', (new AdminAwareUrlGenerator($router))->generate('sulu_admin', [], UrlGeneratorInterface::ABSOLUTE_URL));
    }

    public function testOtherMissingRoutesStillFail(): void
    {
        $router = $this->routerWithoutAdminRoute(new RequestContext());

        $this->expectException(RouteNotFoundException::class);
        (new AdminAwareUrlGenerator($router))->generate('other');
    }

    private function routerWithoutAdminRoute(RequestContext $context): UrlGeneratorInterface
    {
        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willThrowException(new RouteNotFoundException());
        $router->method('getContext')->willReturn($context);

        return $router;
    }
}
