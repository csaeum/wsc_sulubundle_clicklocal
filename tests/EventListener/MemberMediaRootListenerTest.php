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

use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use WSC\SuluSchaufenster\EventListener\MemberMediaRootListener;
use WSC\SuluSchaufenster\Service\MemberCollectionResolver;

final class MemberMediaRootListenerTest extends TestCase
{
    private Security&Stub $security;

    private MemberCollectionResolver&Stub $resolver;

    protected function setUp(): void
    {
        $this->security = $this->createStub(Security::class);
        $this->security->method('getUser')->willReturn(new User());
        $this->resolver = $this->createStub(MemberCollectionResolver::class);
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
     */
    private function control(string $route, array $query = [], array $attributes = []): Request
    {
        $request = new Request($query, [], ['_route' => $route] + $attributes);
        $event = new ControllerEvent($this->createStub(HttpKernelInterface::class), static fn () => null, $request, HttpKernelInterface::MAIN_REQUEST);

        (new MemberMediaRootListener($this->security, $this->resolver))->onKernelController($event);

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

        (new MemberMediaRootListener($this->security, $this->resolver))->onKernelResponse($event);

        return $response;
    }
}
