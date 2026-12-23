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

use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\MediaBundle\Collection\Manager\CollectionManagerInterface;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use WSC\SuluClickLocal\EventListener\MemberMediaRootListener;
use WSC\SuluClickLocal\Service\MemberCollectionResolver;
use WSC\SuluClickLocal\Service\MemberFolderAccess;

final class MemberMediaRootListenerTest extends TestCase
{
    private Security&Stub $security;

    private MemberCollectionResolver&Stub $resolver;

    private MemberFolderAccess&Stub $folderAccess;

    private CollectionManagerInterface&Stub $collectionManager;

    protected function setUp(): void
    {
        $this->security = $this->createStub(Security::class);
        $this->security->method('getUser')->willReturn(new User());
        $this->resolver = $this->createStub(MemberCollectionResolver::class);
        $this->folderAccess = $this->createStub(MemberFolderAccess::class);
        $this->collectionManager = $this->createStub(CollectionManagerInterface::class);
    }

    public function testMediaListWithoutFolderGetsTheOwnFolder(): void
    {
        $this->resolver->method('ownCollectionId')->willReturn(12);

        $request = $this->control('sulu_media.cget_media');

        self::assertSame('12', $request->query->get('collection'));
    }

    public function testFolderListGetsTheOwnFolderAsParent(): void
    {
        $this->resolver->method('ownCollectionId')->willReturn(12);

        $request = $this->control('sulu_media.get_collections');

        self::assertSame('12', $request->query->get('parent'));
    }

    public function testOpenedFolderIsPassedToSulusRightCheck(): void
    {
        $this->resolver->method('ownCollectionId')->willReturn(12);

        $request = $this->control('sulu_media.get_collections', ['parentId' => '13']);

        self::assertSame('13', $request->query->get('parent'));
    }

    public function testExplicitFolderIsNotReplaced(): void
    {
        $this->resolver->method('ownCollectionId')->willReturn(12);

        $request = $this->control('sulu_media.cget_media', ['collection' => '13']);

        self::assertSame('13', $request->query->get('collection'));
    }

    public function testMediaItemIsCheckedAgainstItsOwnFolder(): void
    {
        $this->resolver->method('ownCollectionId')->willReturn(12);
        $this->resolver->method('collectionOfMedia')->willReturn(13);

        $request = $this->control('sulu_media.get_media', [], ['id' => '5']);

        self::assertSame('13', $request->query->get('collection'));
    }

    public function testUsersWithoutOwnFolderAreLeftUntouched(): void
    {
        $this->resolver->method('ownCollectionId')->willReturn(null);

        $request = $this->control('sulu_media.cget_media');

        self::assertNull($request->query->get('collection'));
    }

    public function testMemberCannotChangeFolders(): void
    {
        $this->resolver->method('ownCollectionId')->willReturn(12);

        $this->expectException(AccessDeniedHttpException::class);
        $this->control('sulu_media.delete_collection');
    }

    public function testMemberCanCreateASubfolderInTheOwnTree(): void
    {
        $this->resolver->method('ownCollectionId')->willReturn(12);
        $this->resolver->method('memberRoleId')->willReturn(7);
        $this->resolver->method('isInOwnTree')->willReturnCallback(static fn (int $id): bool => \in_array($id, [12, 14], true));

        $request = $this->control('sulu_media.post_collection', [], [], ['parent' => 14, 'title' => 'Fotos', 'type' => ['id' => 2]]);

        self::assertFalse($request->request->has('type'));
        self::assertSame(14, $request->request->get('parent'));
    }

    public function testMemberCannotCreateAFolderOutsideTheOwnTree(): void
    {
        $this->resolver->method('ownCollectionId')->willReturn(12);
        $this->resolver->method('memberRoleId')->willReturn(7);
        $this->resolver->method('isInOwnTree')->willReturn(false);

        $this->expectException(AccessDeniedHttpException::class);
        $this->control('sulu_media.post_collection', [], [], ['parent' => 99, 'title' => 'Fremd']);
    }

    public function testMemberCannotCreateAFolderWithoutParent(): void
    {
        $this->resolver->method('ownCollectionId')->willReturn(12);

        $this->expectException(AccessDeniedHttpException::class);
        $this->control('sulu_media.post_collection', [], [], ['title' => 'Oben']);
    }

    public function testNewFolderGetsTheRightsOfTheMember(): void
    {
        $this->resolver->method('ownCollectionId')->willReturn(12);
        $this->resolver->method('memberRoleId')->willReturn(7);
        $this->resolver->method('isInOwnTree')->willReturn(true);
        $access = $this->createMock(MemberFolderAccess::class);
        $access->expects(self::once())->method('grant')->with(21, 7);
        $this->folderAccess = $access;

        $request = $this->control('sulu_media.post_collection', [], [], ['parent' => 12, 'title' => 'Fotos']);
        $response = $this->respondTo($request, '{"id":21}');

        self::assertSame(200, $response->getStatusCode());
    }

    public function testFolderIsRemovedWhenTheRightsCannotBeSet(): void
    {
        $this->resolver->method('ownCollectionId')->willReturn(12);
        $this->resolver->method('memberRoleId')->willReturn(7);
        $this->resolver->method('isInOwnTree')->willReturn(true);
        $this->folderAccess->method('grant')->willThrowException(new \RuntimeException('no'));
        $manager = $this->createMock(CollectionManagerInterface::class);
        $manager->expects(self::once())->method('delete')->with(21);
        $this->collectionManager = $manager;

        $request = $this->control('sulu_media.post_collection', [], [], ['parent' => 12, 'title' => 'Fotos']);

        self::assertSame(500, $this->respondTo($request, '{"id":21}')->getStatusCode());
    }

    public function testRenamingDropsTheParentOfTheRequest(): void
    {
        $this->resolver->method('ownCollectionId')->willReturn(12);
        $this->resolver->method('isInOwnTree')->willReturn(true);
        $this->resolver->method('isProtectedFolder')->willReturn(false);

        $request = $this->control('sulu_media.put_collection', [], ['id' => '14'], ['parent' => 1, 'title' => 'Neu']);

        self::assertFalse($request->request->has('parent'));
        self::assertSame('Neu', $request->request->get('title'));
    }

    public function testMemberCannotChangeTheProtectedFolders(): void
    {
        $this->resolver->method('ownCollectionId')->willReturn(12);
        $this->resolver->method('isInOwnTree')->willReturn(true);
        $this->resolver->method('isProtectedFolder')->willReturn(true);

        $this->expectException(AccessDeniedHttpException::class);
        $this->control('sulu_media.delete_collection', [], ['id' => '13']);
    }

    public function testMemberCannotChangeFoldersOfOthers(): void
    {
        $this->resolver->method('ownCollectionId')->willReturn(12);
        $this->resolver->method('isInOwnTree')->willReturn(false);

        $this->expectException(AccessDeniedHttpException::class);
        $this->control('sulu_media.put_collection', [], ['id' => '30'], ['title' => 'Fremd']);
    }

    public function testMemberCanMoveASubfolderInsideTheOwnTree(): void
    {
        $this->resolver->method('ownCollectionId')->willReturn(12);
        $this->resolver->method('isInOwnTree')->willReturn(true);
        $this->resolver->method('isProtectedFolder')->willReturn(false);

        $this->control('sulu_media.post_collection_trigger', ['destination' => '13'], ['id' => '14']);

        $this->addToAssertionCount(1);
    }

    public function testMemberCannotMoveAFolderToAnotherTree(): void
    {
        $this->resolver->method('ownCollectionId')->willReturn(12);
        $this->resolver->method('isInOwnTree')->willReturnCallback(static fn (int $id): bool => 14 === $id);
        $this->resolver->method('isProtectedFolder')->willReturn(false);

        $this->expectException(AccessDeniedHttpException::class);
        $this->control('sulu_media.post_collection_trigger', ['destination' => '30'], ['id' => '14']);
    }

    public function testAdminCanChangeFolders(): void
    {
        $this->resolver->method('ownCollectionId')->willReturn(null);

        $this->control('sulu_media.delete_collection');

        $this->addToAssertionCount(1);
    }

    public function testFlatFolderListShowsOnlyThePathToTheOwnFolder(): void
    {
        $this->resolver->method('ownCollectionId')->willReturn(12);
        $this->resolver->method('visibleCollectionIds')->willReturn([11, 12]);

        $body = (string) \json_encode(['total' => 4, 'pages' => 1, '_embedded' => ['collections' => [['id' => 9], ['id' => 10], ['id' => 11], ['id' => 1]]]]);
        $response = $this->respond('sulu_media.get_collections', ['flat' => 'true'], $body);
        $data = \json_decode((string) $response->getContent(), true);

        self::assertSame([['id' => 11]], $data['_embedded']['collections']);
        self::assertSame(1, $data['total']);
    }

    public function testFlatFolderListIsNotChangedForAdmins(): void
    {
        $this->resolver->method('ownCollectionId')->willReturn(null);

        $body = (string) \json_encode(['total' => 2, '_embedded' => ['collections' => [['id' => 9], ['id' => 1]]]]);

        self::assertSame($body, $this->respond('sulu_media.get_collections', ['flat' => 'true'], $body)->getContent());
    }

    public function testErrorResponsesAreNotTouched(): void
    {
        $this->resolver->method('ownCollectionId')->willReturn(12);

        self::assertSame('{"code":0}', $this->respond('sulu_media.get_collections', ['flat' => 'true'], '{"code":0}', 403)->getContent());
    }

    /**
     * @param array<string, string> $query
     * @param array<string, string> $attributes
     * @param array<string, mixed> $body
     */
    private function control(string $route, array $query = [], array $attributes = [], array $body = []): Request
    {
        $request = new Request($query, $body, ['_route' => $route] + $attributes);
        $event = new ControllerEvent($this->createStub(HttpKernelInterface::class), static fn () => null, $request, HttpKernelInterface::MAIN_REQUEST);

        ($this->listener())->onKernelController($event);

        return $request;
    }

    /**
     * @param array<string, string> $query
     */
    private function respond(string $route, array $query, string $body, int $status = 200): Response
    {
        $request = new Request($query, [], ['_route' => $route]);
        $response = new Response($body, $status);
        $event = new ResponseEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $response);

        ($this->listener())->onKernelResponse($event);

        return $response;
    }

    private function listener(): MemberMediaRootListener
    {
        return new MemberMediaRootListener($this->security, $this->resolver, $this->folderAccess, $this->collectionManager);
    }

    private function respondTo(Request $request, string $body): Response
    {
        $response = new Response($body, 200);
        $event = new ResponseEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $response);

        $this->listener()->onKernelResponse($event);

        return $event->getResponse();
    }
}
