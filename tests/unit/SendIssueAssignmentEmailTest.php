<?php

use App\Commands\SendIssueAssignmentEmail;
use CodeIgniter\Test\CIUnitTestCase;

final class TestableSendIssueAssignmentEmail extends SendIssueAssignmentEmail
{
    public function reportUrl(string $baseUrl, string $reportUuid): string
    {
        return $this->buildReportUrl($baseUrl, $reportUuid);
    }
}

/**
 * @internal
 */
final class SendIssueAssignmentEmailTest extends CIUnitTestCase
{
    private string $originalBaseUrl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalBaseUrl = config('App')->baseURL;
    }

    protected function tearDown(): void
    {
        config('App')->baseURL = $this->originalBaseUrl;
        parent::tearDown();
    }

    public function testCommandUsesDevelopmentBaseUrlForReportLink(): void
    {
        $command = new TestableSendIssueAssignmentEmail(service('logger'), service('commands'));

        $this->assertSame(EXIT_ERROR, $command->run([]));
        $this->assertSame('https://dev.simpleai.co.il/', config('App')->baseURL);
        $this->assertSame(
            'https://dev.simpleai.co.il/report/management/report-uuid',
            $command->reportUrl(config('App')->baseURL, 'report-uuid'),
        );
    }
}
