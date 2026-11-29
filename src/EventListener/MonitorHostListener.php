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

namespace WSC\SuluSchaufenster\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use WSC\SuluSchaufenster\Controller\Website\SlideshowController;
use WSC\SuluSchaufenster\Routing\MonitorHostResolver;

/**
 * Answers the root of a monitor's own sub domain ("rathaus.example.org/") with the slideshow. It has to run before
 * Sulu's own request handling, which refuses every host that is not one of the webspace's URLs, so a route
 * alone is not enough. Every other request is left alone and costs one cache read at most.
 */
#[AsEventListener(event: 'kernel.request', priority: 512)]
final class MonitorHostListener
{
    public function __construct(
        private readonly MonitorHostResolver $resolver,
        private readonly SlideshowController $slideshow,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || '/' !== $request->getPathInfo() || !$request->isMethod('GET') && !$request->isMethod('HEAD')) {
            return;
        }

        $monitor = $this->resolver->monitor($request->getHost());
        if (null !== $monitor) {
            $event->setResponse($this->slideshow->show($monitor));
        }
    }
}
