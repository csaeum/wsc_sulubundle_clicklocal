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

namespace WSC\SuluSchaufenster\Controller\Website;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;
use WSC\SuluSchaufenster\Entity\Monitor;
use WSC\SuluSchaufenster\Routing\MonitorHostCondition;
use WSC\SuluSchaufenster\Service\MonitorHeartbeat;
use WSC\SuluSchaufenster\Service\SlideshowPage;

/**
 * The full-screen page a monitor shows: at "monitor/<identifier>" on any host and at the root of the monitor's own
 * sub domain. No navigation, no cache (every load shows the current slides), not for search engines.
 */
final class SlideshowController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MonitorHostCondition $hostCondition,
        private readonly MonitorHeartbeat $heartbeat,
        private readonly SlideshowPage $page,
        private readonly Environment $twig,
    ) {
    }

    public function byPath(string $identifier): Response
    {
        $monitor = $this->entityManager->getRepository(Monitor::class)->findOneBy(['identifier' => $identifier]);

        return $this->show($monitor instanceof Monitor && $monitor->isActive() ? $monitor : null);
    }

    public function byHost(Request $request): Response
    {
        return $this->show($this->hostCondition->monitor($request->getHost()));
    }

    private function show(?Monitor $monitor): Response
    {
        if (null === $monitor) {
            return $this->headers(new Response('Monitor nicht gefunden.', Response::HTTP_NOT_FOUND, ['Content-Type' => 'text/plain; charset=utf-8']));
        }

        $this->heartbeat->beat($monitor);

        return $this->headers(new Response($this->twig->render('@WSCSuluSchaufenster/slideshow.html.twig', $this->page->build($monitor))));
    }

    private function headers(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
