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
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use WSC\SuluSchaufenster\Admin\EinstellungenAdmin;
use WSC\SuluSchaufenster\Dto\EinstellungenPayload;
use WSC\SuluSchaufenster\Service\GeneralSettings;

/**
 * Admin API of the general settings. The id in the URL is a fixed placeholder and never read: there is one row.
 */
final class EinstellungenController extends AbstractRestController implements SecuredControllerInterface
{
    public function __construct(
        ViewHandlerInterface $viewHandler,
        private readonly GeneralSettings $settings,
    ) {
        parent::__construct($viewHandler);
    }

    public function getAction(): Response
    {
        return $this->handleView($this->view($this->settings->read()));
    }

    public function putAction(Request $request): Response
    {
        try {
            $this->settings->save(EinstellungenPayload::fromArray($request->getPayload()->all()));
        } catch (\InvalidArgumentException $e) {
            return $this->handleView($this->view(['code' => 400, 'message' => $e->getMessage()], 400));
        } catch (\RuntimeException $e) {
            return $this->handleView($this->view(['code' => 503, 'message' => $e->getMessage()], 503));
        }

        return $this->handleView($this->view($this->settings->read()));
    }

    public function getSecurityContext(): string
    {
        return EinstellungenAdmin::SECURITY_CONTEXT;
    }

    public function getLocale(Request $request): ?string
    {
        return null;
    }
}
