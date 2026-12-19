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

namespace WSC\SuluSchaufenster\Service;

use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;

/**
 * Der Router für die Links zum Admin in den Mails (Issue #86).
 *
 * Die Route `sulu_admin` gibt es nur im Admin-Kernel. Läuft ein Job im Website-Kernel (Cron per URL),
 * würde der Link scheitern und die Mail gar nicht gesendet. Dann wird die Adresse aus dem Host der
 * Anfrage und dem Pfad `/admin/` gebaut. Alle anderen Routen gehen unverändert an den Router.
 */
class AdminAwareUrlGenerator implements UrlGeneratorInterface
{
    private const ADMIN_ROUTE = 'sulu_admin';

    public function __construct(private readonly UrlGeneratorInterface $router)
    {
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
    {
        try {
            return $this->router->generate($name, $parameters, $referenceType);
        } catch (RouteNotFoundException $exception) {
            if (self::ADMIN_ROUTE !== $name) {
                throw $exception;
            }
        }

        $context = $this->router->getContext();
        $port = 'https' === $context->getScheme() ? $context->getHttpsPort() : $context->getHttpPort();
        $default = 'https' === $context->getScheme() ? 443 : 80;
        $path = \rtrim($context->getBaseUrl(), '/') . '/admin/';

        return self::ABSOLUTE_URL === $referenceType || self::NETWORK_PATH === $referenceType
            ? $context->getScheme() . '://' . $context->getHost() . ($port === $default ? '' : ':' . $port) . $path
            : $path;
    }

    public function setContext(RequestContext $context): void
    {
        $this->router->setContext($context);
    }

    public function getContext(): RequestContext
    {
        return $this->router->getContext();
    }
}
