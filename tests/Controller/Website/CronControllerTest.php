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

namespace WSC\SuluSchaufenster\Tests\Controller\Website;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use WSC\SuluSchaufenster\Controller\Website\CronController;
use WSC\SuluSchaufenster\Service\CronJobs;

final class CronControllerTest extends TestCase
{
    public function testWrongTokenLooksLikeAnUnknownPage(): void
    {
        $jobs = $this->createMock(CronJobs::class);
        $jobs->expects(self::never())->method('run');

        $this->expectException(NotFoundHttpException::class);
        (new CronController($jobs, 'secret'))->run('other');
    }

    public function testWithoutConfiguredTokenTheUrlIsOff(): void
    {
        $jobs = $this->createMock(CronJobs::class);
        $jobs->expects(self::never())->method('run');

        foreach ([null, ''] as $configured) {
            try {
                (new CronController($jobs, $configured))->run('');
                self::fail('Expected a 404');
            } catch (NotFoundHttpException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testRightTokenRunsTheJobsAndAnswersOk(): void
    {
        $jobs = $this->createMock(CronJobs::class);
        $jobs->expects(self::once())->method('run')->willReturn([]);

        $response = (new CronController($jobs, 'secret'))->run('secret');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame("OK\n", $response->getContent());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertSame('noindex', $response->headers->get('X-Robots-Tag'));
    }

    public function testAFailedJobGives500WithoutDetails(): void
    {
        $jobs = $this->createStub(CronJobs::class);
        $jobs->method('run')->willReturn([CronJobs::SLIDE_EXPIRY]);

        $response = (new CronController($jobs, 'secret'))->run('secret');

        self::assertSame(500, $response->getStatusCode());
        self::assertSame("ERROR\n", $response->getContent());
    }
}
