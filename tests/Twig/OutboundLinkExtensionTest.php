<?php

declare(strict_types=1);

/*
 * This file is part of WSC Sulu ClickLocal Bundle.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

namespace WSC\SuluClickLocal\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use WSC\SuluClickLocal\Service\OutboundLinks;
use WSC\SuluClickLocal\Twig\OutboundLinkExtension;

final class OutboundLinkExtensionTest extends TestCase
{
    public function testTheTemplatesGetTheMarkedUrlAndItIsEscapedInTheAttribute(): void
    {
        $links = $this->createStub(OutboundLinks::class);
        $links->method('tag')->willReturnCallback(static fn (string $url): string => $url . '?utm_source=x&utm_medium=y');

        $twig = new Environment(new ArrayLoader(['t' => '<a href="{{ wsc_clicklocal_outbound(website) }}">x</a>']), ['strict_variables' => true, 'autoescape' => 'html']);
        $twig->addExtension(new OutboundLinkExtension($links));

        self::assertSame('<a href="https://a.example.org/?utm_source=x&amp;utm_medium=y">x</a>', $twig->render('t', ['website' => 'https://a.example.org/']));
    }
}
