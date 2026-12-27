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

namespace WSC\SuluClickLocal\Tests\EventListener;

use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\CategoryBundle\Entity\Category;
use Sulu\Bundle\ContactBundle\Entity\Account;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Sulu\Content\Application\ContentManager\ContentManagerInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Page\Domain\Model\PageInterface;
use Sulu\Page\Domain\Repository\PageRepositoryInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use WSC\SuluClickLocal\Entity\Mitglied;
use WSC\SuluClickLocal\EventListener\MemberPageGuardListener;
use WSC\SuluClickLocal\Service\BranchenTree;
use WSC\SuluClickLocal\Service\MemberAccountResolver;

final class MemberPageGuardListenerTest extends TestCase
{
    private Security&Stub $security;

    private MemberAccountResolver&Stub $members;

    private PageRepositoryInterface&Stub $pages;

    private ContentManagerInterface&Stub $contentManager;

    private BranchenTree&Stub $branchen;

    protected function setUp(): void
    {
        $this->security = $this->createStub(Security::class);
        $this->members = $this->createStub(MemberAccountResolver::class);
        $this->pages = $this->createStub(PageRepositoryInterface::class);
        $this->contentManager = $this->createStub(ContentManagerInterface::class);
        $this->branchen = $this->createStub(BranchenTree::class);
    }

    public function testAdminIsLeftUntouched(): void
    {
        $this->loginAs(false);

        $request = $this->handle('sulu_page.put_page', ['action' => 'unpublish'], ['url' => '/neu']);

        self::assertSame('/neu', $request->request->get('url'));
    }

    #[DataProvider('blockedRoutes')]
    public function testMemberCannotCreateDeleteOrTriggerPages(string $route): void
    {
        $this->loginAs(true);

        $this->expectException(AccessDeniedHttpException::class);
        $this->handle($route, [], []);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function blockedRoutes(): iterable
    {
        yield 'create' => ['sulu_page.post_page'];
        yield 'delete' => ['sulu_page.delete_page'];
        yield 'trigger' => ['sulu_page.post_page_trigger'];
    }

    #[DataProvider('blockedActions')]
    public function testMemberCannotUnpublishOrRemoveTheDraft(string $action): void
    {
        $this->loginAs(true);

        $this->expectException(AccessDeniedHttpException::class);
        $this->handle('sulu_page.put_page', ['action' => $action], []);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function blockedActions(): iterable
    {
        yield 'unpublish' => ['unpublish'];
        yield 'remove draft' => ['remove-draft'];
        yield 'copy locale' => ['copy_locale'];
    }

    #[DataProvider('allowedActions')]
    public function testMemberMaySaveAndPublish(string $action): void
    {
        $this->loginAs(true);
        $this->currentValues(['title' => 'Blumen', 'url' => '/mitglieder/blumen', 'template' => 'clicklocal_mitglied_a']);

        $request = $this->handle('sulu_page.put_page', $action ? ['action' => $action] : [], ['description' => 'Neu']);

        self::assertSame('Neu', $request->request->get('description'));
    }

    public function testMemberWhoNeedsReviewCannotPublish(): void
    {
        $mitglied = $this->createStub(Mitglied::class);
        $mitglied->method('isReviewRequired')->willReturn(true);
        $this->security->method('getUser')->willReturn($this->createStub(User::class));
        $this->members->method('findMitglied')->willReturn($mitglied);

        $this->expectException(AccessDeniedHttpException::class);
        $this->handle('sulu_page.put_page', ['action' => 'publish'], []);
    }

    public function testMemberWhoNeedsReviewMaySaveDrafts(): void
    {
        $mitglied = $this->createStub(Mitglied::class);
        $mitglied->method('isReviewRequired')->willReturn(true);
        $this->security->method('getUser')->willReturn($this->createStub(User::class));
        $this->members->method('findMitglied')->willReturn($mitglied);
        $this->currentValues(['title' => 'Blumen', 'url' => '/mitglieder/blumen', 'template' => 'clicklocal_mitglied_a']);

        $request = $this->handle('sulu_page.put_page', ['action' => 'draft'], ['description' => 'Neu']);

        self::assertSame('Neu', $request->request->get('description'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function allowedActions(): iterable
    {
        yield 'without action' => [''];
        yield 'draft' => ['draft'];
        yield 'publish' => ['publish'];
    }

    public function testProtectedFieldsGetTheCurrentValuesBack(): void
    {
        $this->loginAs(true);
        $this->currentValues(['title' => 'Blumen', 'url' => '/mitglieder/blumen', 'template' => 'clicklocal_mitglied_a']);

        $request = $this->handle('sulu_page.put_page', ['action' => 'publish'], [
            'title' => 'Gehackt',
            'url' => '/mitglieder/gehackt',
            'template' => 'clicklocal_mitglied_b',
            'description' => 'Neu',
        ]);

        self::assertSame('Blumen', $request->request->get('title'));
        self::assertSame('/mitglieder/blumen', $request->request->get('url'));
        self::assertSame('clicklocal_mitglied_a', $request->request->get('template'));
        self::assertSame('Neu', $request->request->get('description'));
    }

    public function testOrganisationFieldsGetTheCurrentValuesBackAndEmptyOnesAreCleared(): void
    {
        $this->loginAs(true);
        $this->currentValues(['title' => 'Blumen', 'url' => '/mitglieder/blumen', 'template' => 'clicklocal_mitglied_a', 'phone' => '09264 1', 'logo' => ['id' => 4]]);

        $request = $this->handle('sulu_page.put_page', ['action' => 'publish'], [
            'phone' => '000',
            'website' => 'https://gehackt.example',
            'street' => 'Gehackt 1',
            'logo' => ['id' => 99],
            'description' => 'Neu',
        ]);

        self::assertSame('09264 1', $request->request->get('phone'));
        self::assertSame(['id' => 4], $request->request->all('logo'));
        // The page has no website: a value sent by the member must not stay
        self::assertNull($request->request->get('website'));
        self::assertNull($request->request->get('street'));
        self::assertSame('Neu', $request->request->get('description'));
    }

    public function testOrganisationFieldsAreNotClearedWhenThePageCannotBeRead(): void
    {
        $this->loginAs(true);
        $this->pages->method('getOneBy')->willThrowException(new \RuntimeException('not found'));

        $request = $this->handle('sulu_page.put_page', ['action' => 'publish'], ['phone' => '000']);

        self::assertSame('000', $request->request->get('phone'));
    }

    public function testProtectedFieldsAreDroppedWhenThePageCannotBeRead(): void
    {
        $this->loginAs(true);
        $this->pages->method('getOneBy')->willThrowException(new \RuntimeException('not found'));

        $request = $this->handle('sulu_page.put_page', ['action' => 'publish'], ['url' => '/x', 'description' => 'Neu']);

        self::assertFalse($request->request->has('url'));
        self::assertSame('Neu', $request->request->get('description'));
    }

    public function testMemberIndustriesOfThePageAreThoseOfTheOrganisation(): void
    {
        $account = $this->createStub(Account::class);
        $category = $this->createStub(Category::class);
        $category->method('getId')->willReturn(12);
        $account->method('getCategories')->willReturn(new ArrayCollection([$category]));
        $mitglied = $this->createStub(Mitglied::class);
        $mitglied->method('getAccount')->willReturn($account);
        $this->security->method('getUser')->willReturn($this->createStub(User::class));
        $this->members->method('findMitglied')->willReturn($mitglied);
        $this->branchen->method('industryIds')->willReturn([10, 11, 12]);
        $this->currentValues(['title' => 'Blumen', 'url' => '/mitglieder/blumen', 'template' => 'clicklocal_mitglied_a']);

        // 11 is an industry the member added on the page, 99 is a category outside the industries
        $request = $this->handle('sulu_page.put_page', ['action' => 'draft'], ['excerptCategories' => [['id' => 11], 99]]);

        self::assertSame([99, 12], $request->request->all('excerptCategories'));
    }

    public function testExcerptCategoriesAreLeftOutWhenTheFormDoesNotSendThem(): void
    {
        $this->loginAs(true);
        $this->currentValues(['title' => 'Blumen', 'url' => '/mitglieder/blumen', 'template' => 'clicklocal_mitglied_a']);

        $request = $this->handle('sulu_page.put_page', ['action' => 'draft'], ['description' => 'Neu']);

        self::assertFalse($request->request->has('excerptCategories'));
    }

    public function testAdminMayChangeTheIndustriesOfThePage(): void
    {
        $this->loginAs(false);

        $request = $this->handle('sulu_page.put_page', ['action' => 'draft'], ['excerptCategories' => [11]]);

        self::assertSame([11], $request->request->all('excerptCategories'));
    }

    public function testOtherRoutesAreIgnored(): void
    {
        $this->loginAs(true);

        $request = $this->handle('sulu_page.get_page', [], ['url' => '/x']);

        self::assertSame('/x', $request->request->get('url'));
    }

    public function testPageDataOfAMemberCarriesTheMemberFlag(): void
    {
        $this->loginAs(true);

        $data = $this->respond('sulu_page.get_page');

        self::assertTrue($data['_member']);
        self::assertSame('Blumen', $data['title']);
    }

    public function testPageDataOfAnAdminHasNoFlag(): void
    {
        $this->loginAs(false);

        self::assertArrayNotHasKey('_member', $this->respond('sulu_page.get_page'));
    }

    public function testOtherResponsesAreNotChanged(): void
    {
        $this->loginAs(true);

        self::assertArrayNotHasKey('_member', $this->respond('sulu_page.get_pages'));
    }

    /**
     * @return array<string, mixed>
     */
    private function respond(string $route): array
    {
        $response = new JsonResponse(['title' => 'Blumen']);
        $event = new ResponseEvent(
            $this->createStub(HttpKernelInterface::class),
            new Request([], [], ['_route' => $route]),
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );

        $this->listener()->onKernelResponse($event);

        return \json_decode((string) $response->getContent(), true);
    }

    private function listener(): MemberPageGuardListener
    {
        return new MemberPageGuardListener($this->security, $this->members, $this->pages, $this->contentManager, $this->branchen);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function currentValues(array $values): void
    {
        $this->pages->method('getOneBy')->willReturn($this->createStub(PageInterface::class));
        $this->contentManager->method('resolve')->willReturn($this->createStub(DimensionContentInterface::class));
        $this->contentManager->method('normalize')->willReturn($values + ['other' => 'x']);
    }

    private function loginAs(bool $isMember): void
    {
        $this->security->method('getUser')->willReturn($this->createStub(User::class));
        $this->members->method('findMitglied')->willReturn($isMember ? $this->createStub(Mitglied::class) : null);
    }

    /**
     * @param array<string, string> $query
     * @param array<string, mixed> $data
     */
    private function handle(string $route, array $query, array $data): Request
    {
        $request = new Request($query, $data, ['_route' => $route, 'id' => 'uuid-1']);
        $event = new ControllerEvent(
            $this->createStub(HttpKernelInterface::class),
            static function (): void {
            },
            $request,
            HttpKernelInterface::MAIN_REQUEST,
        );

        $this->listener()->onKernelController($event);

        return $request;
    }
}
