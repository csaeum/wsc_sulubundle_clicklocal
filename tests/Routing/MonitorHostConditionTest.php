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

namespace WSC\SuluSchaufenster\Tests\Routing;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use WSC\SuluSchaufenster\Entity\Ausrichtung;
use WSC\SuluSchaufenster\Entity\Monitor;
use WSC\SuluSchaufenster\Routing\MonitorHostCondition;

final class MonitorHostConditionTest extends TestCase
{
    public function testFirstPartOfTheHostIsTheIdentifierOfAnActiveMonitor(): void
    {
        $condition = $this->condition($this->monitor(true));

        self::assertTrue($condition->matches(Request::create('https://rathaus.example.org/')));
        self::assertTrue($condition->matches(Request::create('https://RATHAUS.example.org/')), 'host names are case-insensitive');
    }

    public function testInactiveOrUnknownMonitorFallsThroughToTheWebsite(): void
    {
        self::assertFalse($this->condition($this->monitor(false))->matches(Request::create('https://rathaus.example.org/')));
        self::assertFalse($this->condition(null)->matches(Request::create('https://www.example.org/')));
    }

    public function testHostsWithoutSubDomainAreNeverAMonitor(): void
    {
        $condition = $this->condition($this->monitor(true));

        self::assertFalse($condition->matches(Request::create('https://example.org/')));
        self::assertFalse($condition->matches(Request::create('http://localhost/')));
    }

    private function monitor(bool $active): Monitor
    {
        return (new Monitor())->apply('Rathaus', 'rathaus', 5, Ausrichtung::Quer, 1920, 1080, null, $active);
    }

    private function condition(?Monitor $monitor): MonitorHostCondition
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findOneBy')->willReturnCallback(static fn (array $criteria): ?Monitor => 'rathaus' === ($criteria['identifier'] ?? null) ? $monitor : null);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);

        return new MonitorHostCondition($entityManager);
    }
}
