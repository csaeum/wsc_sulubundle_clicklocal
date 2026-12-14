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

use Doctrine\ORM\EntityManagerInterface;
use FOS\RestBundle\View\ViewHandlerInterface;
use Sulu\Component\Rest\AbstractRestController;
use Sulu\Component\Rest\ListBuilder\PaginatedRepresentation;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use WSC\SuluSchaufenster\Admin\AdminSlidesAdmin;
use WSC\SuluSchaufenster\Admin\MeineSlidesAdmin;
use WSC\SuluSchaufenster\Entity\Monitor;

/**
 * The active monitors for the selection in the member's slide form: read only, with the picture size a slide needs.
 * The right is the one of "Meine Slides" (members do not get the admin view of the monitors) or the one of
 * "Admin-Slides", which uses the same selection field.
 */
final class MeineMonitoreController extends AbstractRestController implements SecuredControllerInterface
{
    public function __construct(
        ViewHandlerInterface $viewHandler,
        private readonly EntityManagerInterface $entityManager,
        private readonly SecurityCheckerInterface $securityChecker,
    ) {
        parent::__construct($viewHandler);
    }

    public function cgetAction(Request $request): Response
    {
        /** @var list<Monitor> $monitors */
        $monitors = $this->entityManager->getRepository(Monitor::class)->findBy(['active' => true], ['name' => 'ASC']);

        // The selection field asks for the ids it already holds with "ids"
        $ids = \array_filter(\array_map('intval', \explode(',', $request->query->getString('ids'))));
        if ([] !== $ids) {
            $monitors = \array_values(\array_filter($monitors, static fn (Monitor $monitor): bool => \in_array($monitor->getId(), $ids, true)));
        }

        $items = \array_map(static function (Monitor $monitor): array {
            $minimum = $monitor->minimumSize();
            $recommended = $monitor->recommendedSize();

            return [
                'id' => $monitor->getId(),
                'name' => $monitor->getName(),
                'size' => \sprintf('%d × %d (mindestens %d × %d)', $recommended['width'], $recommended['height'], $minimum['width'], $minimum['height']),
            ];
        }, $monitors);

        return $this->handleView($this->view(new PaginatedRepresentation($items, MeineSlidesAdmin::MONITORS_RESOURCE_KEY, 1, \max(1, \count($items)), \count($items))));
    }

    public function getSecurityContext(): string
    {
        return $this->securityChecker->hasPermission(AdminSlidesAdmin::SECURITY_CONTEXT, PermissionTypes::VIEW)
            ? AdminSlidesAdmin::SECURITY_CONTEXT
            : MeineSlidesAdmin::SECURITY_CONTEXT;
    }

    public function getLocale(Request $request): ?string
    {
        return null;
    }
}
