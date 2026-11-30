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
use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use WSC\SuluSchaufenster\Admin\SlidePruefungAdmin;
use WSC\SuluSchaufenster\Service\SlideReview;

/**
 * Admin API of "Slides prüfen". Only for users with the right of SlidePruefungAdmin. Drafts and slides of the
 * community are answered like slides that do not exist.
 */
final class SlidePruefungController extends AbstractRestController implements SecuredControllerInterface
{
    public function __construct(
        ViewHandlerInterface $viewHandler,
        private readonly Security $security,
        private readonly SlideReview $review,
    ) {
        parent::__construct($viewHandler);
    }

    public function cgetAction(Request $request): Response
    {
        $page = \max(1, $request->query->getInt('page', 1));
        $limit = \max(1, $request->query->getInt('limit', 10));
        $result = $this->review->list($page, $limit);

        return $this->handleView($this->view(new PaginatedRepresentation(
            $result['items'],
            SlidePruefungAdmin::RESOURCE_KEY,
            $page,
            \min(100, $limit),
            $result['total'],
        )));
    }

    public function getAction(int $id): Response
    {
        $slide = $this->review->find($id);

        return null === $slide ? $this->notFound() : $this->handleView($this->view($this->review->detail($slide)));
    }

    public function putAction(Request $request, int $id): Response
    {
        $slide = $this->review->find($id);
        if (null === $slide) {
            return $this->notFound();
        }

        $data = $request->getPayload()->all();
        $decision = \is_string($data['decision'] ?? null) ? $data['decision'] : '';
        if ('' !== $decision) {
            $user = $this->security->getUser();
            if (!$user instanceof UserInterface) {
                return $this->handleView($this->view(['code' => 403, 'message' => 'Nicht angemeldet.'], 403));
            }

            try {
                $this->review->decide(
                    $slide,
                    $decision,
                    \is_string($data['reason'] ?? null) ? $data['reason'] : '',
                    (int) $user->getId(),
                    $user->getFullName(),
                );
            } catch (\InvalidArgumentException $e) {
                return $this->handleView($this->view(['code' => 400, 'message' => $e->getMessage()], 400));
            }
        }

        return $this->handleView($this->view($this->review->detail($slide)));
    }

    public function getSecurityContext(): string
    {
        return SlidePruefungAdmin::SECURITY_CONTEXT;
    }

    public function getLocale(Request $request): ?string
    {
        return null;
    }

    private function notFound(): Response
    {
        return $this->handleView($this->view(['code' => 404, 'message' => 'Slide nicht gefunden.'], 404));
    }
}
