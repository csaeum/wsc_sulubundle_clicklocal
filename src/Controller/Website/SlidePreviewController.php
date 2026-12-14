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

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;
use WSC\SuluSchaufenster\Service\SlidePreview;

/**
 * Renders the preview panel of the slide form with the template of the slideshow. Called by Sulu's preview kernel
 * with the defaults of SlidePreviewProvider as request attributes.
 */
final class SlidePreviewController
{
    public function __construct(
        private readonly SlidePreview $preview,
        private readonly Environment $twig,
    ) {
    }

    public function preview(Request $request): Response
    {
        $monitorIds = $request->attributes->get('monitorIds');
        $data = $this->preview->build(
            \is_string($request->attributes->get('title')) ? $request->attributes->get('title') : '',
            (int) $request->attributes->get('mediaId'),
            \array_values(\array_filter(\array_map('intval', \is_array($monitorIds) ? $monitorIds : []))),
            (int) $request->attributes->get('mitgliedId'),
        );

        // Sulu asks twice: once for the whole page and once ("partial") for only the block that changes with the form
        $template = '@WSCSuluSchaufenster/slideshow.html.twig';
        $html = true === $request->attributes->get('partial')
            ? $this->twig->load($template)->renderBlock('content', $data)
            : $this->twig->render($template, $data);

        return new Response($html, Response::HTTP_OK, ['Cache-Control' => 'no-store, private']);
    }
}
