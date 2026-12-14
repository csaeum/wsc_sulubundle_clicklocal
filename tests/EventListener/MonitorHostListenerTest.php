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

namespace WSC\SuluSchaufenster\Tests\EventListener;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Twig\Environment;
use WSC\SuluSchaufenster\Controller\Website\SlideshowController;
use WSC\SuluSchaufenster\Entity\Ausrichtung;
use WSC\SuluSchaufenster\Entity\Monitor;
use WSC\SuluSchaufenster\EventListener\MonitorHostListener;
use WSC\SuluSchaufenster\Routing\MonitorHostResolver;
use WSC\SuluSchaufenster\Service\MonitorHeartbeat;
use WSC\SuluSchaufenster\Service\SlideshowPage;

final class MonitorHostListenerTest extends TestCase
{
    public function testRootOfAMonitorHostIsAnsweredWithTheSlideshow(): void
    {
        $event = $this->event('https://rathaus.example.org/');

        $this->listener($this->monitor())($event);

        self::assertNotNull($event->getResponse());
        self::assertSame('noindex, nofollow', $event->getResponse()->headers->get('X-Robots-Tag'));
        self::assertStringContainsString('no-store', (string) $event->getResponse()->headers->get('Cache-Control'));
    }

    public function testOtherHostsPathsAndMethodsAreLeftAlone(): void
    {
        $listener = $this->listener($this->monitor());

        foreach ([$this->event('https://www.example.org/'), $this->event('https://rathaus.example.org/seite'), $this->event('https://rathaus.example.org/', 'POST')] as $event) {
            $listener($event);
            self::assertNull($event->getResponse());
        }
    }

    public function testSubRequestsAreLeftAlone(): void
    {
        $event = $this->event('https://rathaus.example.org/', 'GET', HttpKernelInterface::SUB_REQUEST);

        $this->listener($this->monitor())($event);

        self::assertNull($event->getResponse());
    }

    private function monitor(): Monitor
    {
        return (new Monitor())->apply('Rathaus', 'rathaus', 5, Ausrichtung::Quer, 1920, 1080, null, true);
    }

    private function event(string $url, string $method = 'GET', int $type = HttpKernelInterface::MAIN_REQUEST): RequestEvent
    {
        return new RequestEvent($this->createStub(HttpKernelInterface::class), Request::create($url, $method), $type);
    }

    private function listener(Monitor $monitor): MonitorHostListener
    {
        $resolver = $this->createStub(MonitorHostResolver::class);
        $resolver->method('monitor')->willReturnCallback(static fn (string $host): ?Monitor => 'rathaus.example.org' === $host ? $monitor : null);

        $page = $this->createStub(SlideshowPage::class);
        $page->method('build')->willReturn(['name' => 'Rathaus', 'slides' => [], 'intervalSeconds' => 5, 'reloadAfterSeconds' => 60]);
        $twig = $this->createStub(Environment::class);
        $twig->method('render')->willReturn('<html></html>');

        $controller = new SlideshowController($this->createStub(EntityManagerInterface::class), $this->createStub(MonitorHeartbeat::class), $page, $twig);

        return new MonitorHostListener($resolver, $controller);
    }
}
