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

namespace WSC\SuluSchaufenster\Controller\Admin;

use FOS\RestBundle\View\ViewHandlerInterface;
use Sulu\Component\Rest\AbstractRestController;
use Sulu\Component\Rest\ListBuilder\PaginatedRepresentation;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use WSC\SuluSchaufenster\Admin\AdminSlidesAdmin;
use WSC\SuluSchaufenster\Service\CommunitySlides;

/**
 * Admin API of "Admin-Slides": the slides of the community. Only for users with the right of AdminSlidesAdmin,
 * the slides of members are not reachable here (a member's slide is answered like one that does not exist).
 */
final class AdminSlidesController extends AbstractRestController implements SecuredControllerInterface
{
    public function __construct(
        ViewHandlerInterface $viewHandler,
        private readonly CommunitySlides $slides,
    ) {
        parent::__construct($viewHandler);
    }

    public function cgetAction(Request $request): Response
    {
        $page = \max(1, $request->query->getInt('page', 1));
        $limit = \max(1, $request->query->getInt('limit', 10));
        $result = $this->slides->list($page, $limit);

        return $this->handleView($this->view(new PaginatedRepresentation(
            $result['items'],
            AdminSlidesAdmin::RESOURCE_KEY,
            $page,
            \min(100, $limit),
            $result['total'],
        )));
    }

    public function getAction(int $id): Response
    {
        $slide = $this->slides->find($id);

        return null === $slide ? $this->notFound() : $this->handleView($this->view($this->slides->detail($slide)));
    }

    public function postAction(Request $request): Response
    {
        try {
            $slide = $this->slides->create($request->getPayload()->all());
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        }

        return $this->handleView($this->view($this->slides->detail($slide)));
    }

    public function putAction(Request $request, int $id): Response
    {
        $slide = $this->slides->find($id);
        if (null === $slide) {
            return $this->notFound();
        }

        try {
            $slide = $this->slides->update($slide, $request->getPayload()->all());
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        }

        return $this->handleView($this->view($this->slides->detail($slide)));
    }

    public function deleteAction(int $id): Response
    {
        return $this->slides->delete($id) ? new Response('', Response::HTTP_NO_CONTENT) : $this->notFound();
    }

    public function getSecurityContext(): string
    {
        return AdminSlidesAdmin::SECURITY_CONTEXT;
    }

    public function getLocale(Request $request): ?string
    {
        return null;
    }

    private function notFound(): Response
    {
        return $this->handleView($this->view(['code' => 404, 'message' => 'Slide nicht gefunden.'], 404));
    }

    private function error(string $message): Response
    {
        return $this->handleView($this->view(['code' => 400, 'message' => $message], 400));
    }
}
