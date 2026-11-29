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

namespace WSC\SuluSchaufenster\Routing;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Routing\Attribute\AsRoutingConditionService;
use Symfony\Component\HttpFoundation\Request;
use WSC\SuluSchaufenster\Entity\Monitor;

/**
 * Decides whether a request is for a monitor: the first part of the host name is the identifier of an active
 * monitor ("rathaus.example.org" for the monitor "rathaus"). Used as the condition of the host route, so every
 * other host (the website itself, "www") falls through to the normal website routing.
 */
#[AsRoutingConditionService(alias: 'wsc_schaufenster_monitor_host')]
class MonitorHostCondition
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function matches(Request $request): bool
    {
        return null !== $this->monitor($request->getHost());
    }

    public function monitor(string $host): ?Monitor
    {
        $labels = \explode('.', \strtolower($host));
        // "localhost" and "example.org" are no monitor addresses: a monitor needs a sub domain
        if (\count($labels) < 3 || 1 !== \preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $labels[0])) {
            return null;
        }

        $monitor = $this->entityManager->getRepository(Monitor::class)->findOneBy(['identifier' => $labels[0]]);

        return $monitor instanceof Monitor && $monitor->isActive() ? $monitor : null;
    }
}
