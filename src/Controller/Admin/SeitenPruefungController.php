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
use WSC\SuluSchaufenster\Admin\SeitenPruefungAdmin;
use WSC\SuluSchaufenster\Service\PageReview;

/**
 * Admin API of "Seiten prüfen". Only for users with the right of SeitenPruefungAdmin. Members without review
 * duty are answered like members that do not exist.
 */
final class SeitenPruefungController extends AbstractRestController implements SecuredControllerInterface
{
    public function __construct(
        ViewHandlerInterface $viewHandler,
        private readonly Security $security,
        private readonly PageReview $review,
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
            SeitenPruefungAdmin::RESOURCE_KEY,
            $page,
            \min(100, $limit),
            $result['total'],
        )));
    }

    public function getAction(int $id): Response
    {
        $member = $this->review->find($id);

        return null === $member ? $this->notFound() : $this->handleView($this->view($this->review->detail($member)));
    }

    public function putAction(Request $request, int $id): Response
    {
        $member = $this->review->find($id);
        if (null === $member) {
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
                    $member,
                    $decision,
                    \is_string($data['reason'] ?? null) ? $data['reason'] : '',
                    (int) $user->getId(),
                    $user->getFullName(),
                );
            } catch (\InvalidArgumentException $e) {
                return $this->handleView($this->view(['code' => 400, 'message' => $e->getMessage()], 400));
            }
        }

        return $this->handleView($this->view($this->review->detail($member)));
    }

    public function getSecurityContext(): string
    {
        return SeitenPruefungAdmin::SECURITY_CONTEXT;
    }

    public function getLocale(Request $request): ?string
    {
        return null;
    }

    private function notFound(): Response
    {
        return $this->handleView($this->view(['code' => 404, 'message' => 'Mitglied nicht gefunden.'], 404));
    }
}
