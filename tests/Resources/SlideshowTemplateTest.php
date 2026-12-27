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

namespace WSC\SuluClickLocal\Tests\Resources;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * Renders the real slideshow template (issue #137). The script of the template runs only in a browser, so here
 * only what the server decides is checked: logo, bar and the places the script needs.
 */
final class SlideshowTemplateTest extends TestCase
{
    public function testLogoAndBarAreShownForASlideshowWithSeveralSlides(): void
    {
        $html = $this->render($this->data(2, '/uploads/media/wsc_slideshow_logo/01/7-logo.png?v=1-0'));

        self::assertStringContainsString('<img class="logo oben_rechts" src="/uploads/media/wsc_slideshow_logo/01/7-logo.png?v=1-0" alt="">', $html);
        self::assertStringContainsString('id="bar"', $html);
        self::assertStringContainsString('data-interval="5"', $html);
        self::assertStringContainsString('<script>', $html);
    }

    public function testTheLogoClassFollowsThePositionOfTheMonitor(): void
    {
        foreach (['oben_links', 'unten_mitte', 'mitte_rechts'] as $position) {
            $html = $this->render($this->data(3, '/u/logo.png', $position));
            self::assertStringContainsString('<img class="logo ' . $position . '" src="/u/logo.png"', $html);
        }
    }

    public function testNoLogoWithoutOneAndNoBarForASingleSlide(): void
    {
        $html = $this->render($this->data(1, ''));

        self::assertStringNotContainsString('<img class="logo"', $html);
        self::assertStringNotContainsString('id="bar"', $html, 'one slide runs until the next load, there is no step to count');
    }

    public function testNoBarAndNoLogoElementForAnEmptyShow(): void
    {
        $html = $this->render($this->data(0, '/u/logo.png'));

        self::assertStringContainsString('class="fallback"', $html);
        self::assertStringNotContainsString('id="bar"', $html);
    }

    public function testTheLogoAddressIsEscaped(): void
    {
        $html = $this->render($this->data(2, '/u/a"><script>alert(1)</script>.png'));

        self::assertStringNotContainsString('<script>alert(1)', $html);
    }

    public function testPreviewShowsTheLogoInsideTheFrameWithoutScriptBarOrArrows(): void
    {
        $data = $this->data(1, '/u/logo.png') + ['preview' => true, 'title' => 'Angebot', 'frame' => ['width' => 1920, 'height' => 1080], 'hints' => []];
        $html = $this->render($data);

        self::assertMatchesRegularExpression('#<div class="frame"[^>]*><img src="/u/0.jpg" alt="Slide 0"><img class="logo oben_rechts" src="/u/logo.png" alt=""></div>#', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('id="bar"', $html);
    }

    public function testNavigationByHandIsOnlyInTheScriptAndOnlyWithTheParameter(): void
    {
        $html = $this->render($this->data(3, ''));

        // The arrows are made by the script when the address has ?nav: nothing of them is in the page itself
        self::assertStringNotContainsString('<button', $html);
        self::assertStringContainsString('/[?&]nav(=|&|$)/.test(location.search)', $html);
    }

    /**
     * @return array<string, mixed>
     */
    private function data(int $slides, string $logoUrl, string $position = 'oben_rechts'): array
    {
        $list = [];
        for ($i = 0; $i < $slides; ++$i) {
            $list[] = ['id' => $i + 1, 'url' => '/u/' . $i . '.jpg', 'title' => 'Slide ' . $i];
        }

        return ['name' => 'Rathaus', 'slides' => $list, 'intervalSeconds' => 5, 'reloadAfterSeconds' => 60, 'logoUrl' => $logoUrl, 'logoPosition' => $position];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function render(array $data): string
    {
        $twig = new Environment(new FilesystemLoader(__DIR__ . '/../../src/Resources/views'), ['strict_variables' => true, 'autoescape' => 'html']);

        return $twig->render('slideshow.html.twig', $data);
    }
}
