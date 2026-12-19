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

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use WSC\SuluSchaufenster\Service\CronJobs;

/**
 * Runs the jobs of the bundle by URL, for hosts whose cron jobs can only call a URL (issue #86).
 * The URL is only active when the env variable CRON_TOKEN is set (the same value as for the task URL of the
 * project) and expects exactly that token. A wrong or missing token looks like any unknown page.
 */
final class CronController
{
    public function __construct(
        private readonly CronJobs $jobs,
        private readonly ?string $cronToken,
    ) {
    }

    /**
     * @throws NotFoundHttpException when no token is configured or the token does not match
     */
    public function run(string $token): Response
    {
        if (null === $this->cronToken || '' === $this->cronToken || !\hash_equals($this->cronToken, $token)) {
            throw new NotFoundHttpException();
        }

        $failed = $this->jobs->run(new \DateTimeImmutable());
        $response = [] === $failed
            ? new Response("OK\n", Response::HTTP_OK, ['Content-Type' => 'text/plain; charset=UTF-8'])
            // The details are in the log, the caller only sees the status
            : new Response("ERROR\n", Response::HTTP_INTERNAL_SERVER_ERROR, ['Content-Type' => 'text/plain; charset=UTF-8']);

        // Every call has to reach PHP, never the HTTP cache
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
