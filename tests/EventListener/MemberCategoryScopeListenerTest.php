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

namespace WSC\SuluSchaufenster\Tests\EventListener;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\EventListener\MemberCategoryScopeListener;
use WSC\SuluSchaufenster\Service\MemberAccountResolver;

final class MemberCategoryScopeListenerTest extends TestCase
{
    private Security&Stub $security;

    private MemberAccountResolver&Stub $members;

    private Connection&Stub $connection;

    protected function setUp(): void
    {
        $this->security = $this->createStub(Security::class);
        $this->members = $this->createStub(MemberAccountResolver::class);
        $this->connection = $this->createStub(Connection::class);
    }

    public function testAdminIsLeftUntouched(): void
    {
        $this->loginAs(false);
        $request = $this->handle('sulu_category.get_categories', ['rootKey' => 'extern']);

        self::assertSame('extern', $request->query->get('rootKey'));
    }

    public function testMemberListIsForcedToTheIndustryBranch(): void
    {
        $this->loginAs(true);
        $request = $this->handle('sulu_category.get_categories', ['rootKey' => 'extern', 'includeRoot' => 'true']);

        self::assertSame('branchen', $request->query->get('rootKey'));
        self::assertSame('false', $request->query->get('includeRoot'));
    }

    public function testMemberMayListChildrenOfAnIndustry(): void
    {
        $this->loginAs(true);
        $this->connection->method('fetchOne')->willReturn(1);

        $request = $this->handle('sulu_category.get_categories', ['parentId' => '10']);

        self::assertSame('branchen', $request->query->get('rootKey'));
    }

    public function testMemberCannotListChildrenOfAnOtherCategory(): void
    {
        $this->loginAs(true);
        $this->connection->method('fetchOne')->willReturn(0);

        $this->expectException(AccessDeniedHttpException::class);
        $this->handle('sulu_category.get_categories', ['parentId' => '9']);
    }

    public function testMemberCannotRequestForeignIds(): void
    {
        $this->loginAs(true);
        $this->connection->method('fetchOne')->willReturn(1); // only one of two ids is inside

        $this->expectException(AccessDeniedHttpException::class);
        $this->handle('sulu_category.get_categories', ['ids' => '10,9']);
    }

    public function testMemberCannotUseIdZeroOrText(): void
    {
        $this->loginAs(true);

        $this->expectException(AccessDeniedHttpException::class);
        $this->handle('sulu_category.get_categories', ['ids' => 'abc']);
    }

    public function testMemberMayReadAnIndustry(): void
    {
        $this->loginAs(true);
        $this->connection->method('fetchOne')->willReturn(1);

        $this->handle('sulu_category.get_category', [], ['id' => '10']);

        $this->addToAssertionCount(1);
    }

    public function testMemberCannotReadAForeignCategory(): void
    {
        $this->loginAs(true);
        $this->connection->method('fetchOne')->willReturn(0);

        $this->expectException(AccessDeniedHttpException::class);
        $this->handle('sulu_category.get_category', [], ['id' => '9']);
    }

    #[DataProvider('writeRoutes')]
    public function testMemberCannotChangeCategories(string $route): void
    {
        $this->loginAs(true);

        $this->expectException(AccessDeniedHttpException::class);
        $this->handle($route);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function writeRoutes(): iterable
    {
        foreach (['post_category', 'put_category', 'patch_category', 'delete_category', 'post_category_trigger', 'post_category_keyword'] as $route) {
            yield $route => ['sulu_category.' . $route];
        }
    }

    public function testOtherRoutesAreIgnored(): void
    {
        $security = $this->createMock(Security::class);
        $security->expects(self::never())->method('getUser');
        $event = new ControllerEvent($this->createStub(HttpKernelInterface::class), static fn () => null, new Request([], [], ['_route' => 'sulu_page.get_pages']), HttpKernelInterface::MAIN_REQUEST);

        (new MemberCategoryScopeListener($security, $this->members, $this->connection, 'branchen'))->onKernelController($event);
    }

    private function loginAs(bool $isMember): void
    {
        $this->security->method('getUser')->willReturn(new User());
        $this->members->method('findMitglied')->willReturn($isMember ? $this->createStub(Mitglied::class) : null);
    }

    /**
     * @param array<string, string> $query
     * @param array<string, string> $attributes
     */
    private function handle(string $route, array $query = [], array $attributes = []): Request
    {
        $request = new Request($query, [], ['_route' => $route] + $attributes);
        $event = new ControllerEvent($this->createStub(HttpKernelInterface::class), static fn () => null, $request, HttpKernelInterface::MAIN_REQUEST);

        (new MemberCategoryScopeListener($this->security, $this->members, $this->connection, 'branchen'))->onKernelController($event);

        return $request;
    }
}
