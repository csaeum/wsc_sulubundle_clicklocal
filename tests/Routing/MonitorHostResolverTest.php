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
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use WSC\SuluSchaufenster\Entity\Ausrichtung;
use WSC\SuluSchaufenster\Entity\Monitor;
use WSC\SuluSchaufenster\Routing\MonitorHostResolver;

final class MonitorHostResolverTest extends TestCase
{
    public function testFirstPartOfTheHostIsTheIdentifierOfAnActiveMonitor(): void
    {
        $resolver = $this->resolver(['rathaus'], $this->monitor(true));

        self::assertSame('Rathaus', $resolver->monitor('rathaus.example.org')?->getName());
        self::assertSame('Rathaus', $resolver->monitor('RATHAUS.example.org')?->getName(), 'host names are case-insensitive');
    }

    public function testUnknownOrInactiveMonitorIsNoMonitor(): void
    {
        self::assertNull($this->resolver(['rathaus'], $this->monitor(false))->monitor('rathaus.example.org'));
        self::assertNull($this->resolver([], null)->monitor('www.example.org'));
        self::assertNull($this->resolver(['rathaus'], $this->monitor(true))->monitor('www.example.org'));
    }

    public function testHostsWithoutSubDomainAreNeverAMonitor(): void
    {
        $resolver = $this->resolver(['rathaus', 'example'], $this->monitor(true));

        self::assertNull($resolver->monitor('example.org'));
        self::assertNull($resolver->monitor('localhost'));
        self::assertNull($resolver->monitor('-x.example.org'));
    }

    public function testTheIdentifiersAreReadOnceAndKept(): void
    {
        $queries = 0;
        $resolver = $this->resolver(['rathaus'], $this->monitor(true), $queries);

        $resolver->monitor('www.example.org');
        $resolver->monitor('www.example.org');
        $resolver->monitor('rathaus.example.org');

        self::assertSame(1, $queries);
    }

    private function monitor(bool $active): Monitor
    {
        return (new Monitor())->apply('Rathaus', 'rathaus', 5, Ausrichtung::Quer, 1920, 1080, null, $active);
    }

    /**
     * @param list<string> $identifiers
     */
    private function resolver(array $identifiers, ?Monitor $monitor, int &$queries = 0): MonitorHostResolver
    {
        $query = $this->createStub(Query::class);
        $query->method('getArrayResult')->willReturnCallback(static function () use ($identifiers, &$queries): array {
            ++$queries;

            return \array_map(static fn (string $identifier): array => ['identifier' => $identifier], $identifiers);
        });
        $builder = $this->createStub(QueryBuilder::class);
        foreach (['select', 'from', 'where'] as $method) {
            $builder->method($method)->willReturnSelf();
        }
        $builder->method('getQuery')->willReturn($query);

        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findOneBy')->willReturn($monitor);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('createQueryBuilder')->willReturn($builder);
        $entityManager->method('getRepository')->willReturn($repository);

        return new MonitorHostResolver($entityManager, new ArrayAdapter());
    }
}
