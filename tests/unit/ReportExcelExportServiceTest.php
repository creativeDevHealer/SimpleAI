<?php

use App\Controllers\Api\ReportExportController;
use App\Services\ReportExcelExportService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Ramsey\Uuid\Uuid;

final class ReportExcelExportServiceTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testExcelExportRequiresAuthentication(): void
    {
        $result = $this->withHeaders(['Content-Type' => 'application/json'])
            ->post('api/report-exports/excel', [
                'report_uuids' => ['11111111-1111-4111-8111-111111111111'],
            ]);

        $this->assertSame(401, $result->response()->getStatusCode());
    }

    public function testExcelExportRejectsEmptySelection(): void
    {
        $response = $this->callAuthenticatedController(['report_uuids' => []]);

        $this->assertSame(400, $response->getStatusCode());
    }

    public function testExcelExportRejectsMalformedUuid(): void
    {
        $response = $this->callAuthenticatedController(['report_uuids' => ['not-a-uuid']]);

        $this->assertSame(400, $response->getStatusCode());
    }

    public function testExcelExportRejectsMoreThanFiveHundredReports(): void
    {
        $reportUuids = array_map(
            static fn(): string => Uuid::uuid4()->toString(),
            range(1, 501)
        );
        $response = $this->callAuthenticatedController(['report_uuids' => $reportUuids]);

        $this->assertSame(422, $response->getStatusCode());
    }

    public function testWorkbookCountsStatusesPerIssueInsteadOfDefectRow(): void
    {
        $service = (new ReflectionClass(ReportExcelExportService::class))
            ->newInstanceWithoutConstructor();

        $spreadsheet = $service->buildWorkbook([[
            'report' => [
                'id' => 10,
                'file_name' => 'דוח לדוגמה',
                'client_name' => 'לקוח',
                'address' => 'תל אביב',
                'visit_date' => '2026-08-13',
            ],
            'categories' => [[
                'id' => 20,
                'report_id' => 10,
                'name' => 'חשמל',
                'display_order' => 0,
            ]],
            'issues' => [[
                'id' => 30,
                'report_id' => 10,
                'category_id' => 20,
                'name' => 'לוח חשמל',
                'recommendation' => 'לתקן',
                'location' => 'קומה 1',
                'status' => 'completed',
                'control_status' => 'invalid',
                'has_image' => true,
                'defects' => [
                    ['description' => 'מכסה חסר'],
                    ['description' => 'סימון חסר'],
                ],
            ]],
        ]]);

        $temporaryPath = tempnam(sys_get_temp_dir(), 'xlsx-test-');
        try {
            (new Xlsx($spreadsheet))->save($temporaryPath);
            $reloaded = IOFactory::load($temporaryPath);
            $sheet = $reloaded->getActiveSheet();

            $this->assertSame('1.1.1', $sheet->getCell('A8')->getValue());
            $this->assertSame('1.1.2', $sheet->getCell('A9')->getValue());
            $this->assertSame('כן', $sheet->getCell('G8')->getValue());
            $this->assertSame(1, $sheet->getCell('J10')->getValue());
            $this->assertSame(1, $sheet->getCell('J11')->getValue());
            $this->assertSame(1, $sheet->getCell('N10')->getValue());
            $this->assertSame(1, $sheet->getCell('N11')->getValue());

            $reloaded->disconnectWorksheets();
        } finally {
            $spreadsheet->disconnectWorksheets();
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }

    public function testWorkbookAlwaysUsesDefectLevelItemNumber(): void
    {
        $service = (new ReflectionClass(ReportExcelExportService::class))
            ->newInstanceWithoutConstructor();

        $spreadsheet = $service->buildWorkbook([[
            'report' => ['id' => 10, 'file_name' => 'Single defect report'],
            'categories' => [[
                'id' => 20,
                'report_id' => 10,
                'name' => 'Category',
                'display_order' => 0,
            ]],
            'issues' => [[
                'id' => 30,
                'report_id' => 10,
                'category_id' => 20,
                'name' => 'Issue',
                'status' => 'not-handled',
                'control_status' => 'valid',
                'has_image' => false,
                'defects' => [['description' => 'Only defect']],
            ]],
        ]]);

        try {
            $this->assertSame('1.1.1', $spreadsheet->getActiveSheet()->getCell('A8')->getValue());
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    public function testWorkbookAggregatesPercentagesAcrossAllIssues(): void
    {
        $service = (new ReflectionClass(ReportExcelExportService::class))
            ->newInstanceWithoutConstructor();

        $spreadsheet = $service->buildWorkbook([
            $this->createWorkbookBundle(10, [[
                'status' => 'completed',
                'control_status' => 'valid',
                'has_image' => true,
            ]]),
            $this->createWorkbookBundle(20, [
                ['status' => 'not-handled', 'control_status' => 'invalid', 'has_image' => true],
                ['status' => 'not-handled', 'control_status' => 'invalid', 'has_image' => false],
                ['status' => 'not-handled', 'control_status' => 'needs-improvement', 'has_image' => false],
            ]),
        ]);

        try {
            $sheet = $spreadsheet->getActiveSheet();
            $summaryRow = null;
            for ($row = 1; $row <= $sheet->getHighestRow(); $row++) {
                if ($sheet->getCell("A{$row}")->getValue() === 'סיכום כלל הדוחות') {
                    $summaryRow = $row;
                    break;
                }
            }

            $this->assertNotNull($summaryRow);
            $this->assertSame('סה״כ', $sheet->getCell('F' . ($summaryRow + 2))->getValue());
            $this->assertSame(2, $sheet->getCell('G' . ($summaryRow + 2))->getValue());
            $this->assertSame(1, $sheet->getCell('J' . ($summaryRow + 2))->getValue());
            $this->assertSame(3, $sheet->getCell('K' . ($summaryRow + 2))->getValue());
            $this->assertSame(0.5, $sheet->getCell('G' . ($summaryRow + 3))->getValue());
            $this->assertSame(0.25, $sheet->getCell('J' . ($summaryRow + 3))->getValue());
            $this->assertSame(0.75, $sheet->getCell('K' . ($summaryRow + 3))->getValue());
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    private function createWorkbookBundle(int $reportId, array $issues): array
    {
        return [
            'report' => ['id' => $reportId, 'file_name' => "Report {$reportId}"],
            'categories' => [[
                'id' => $reportId,
                'report_id' => $reportId,
                'name' => 'Category',
                'display_order' => 0,
            ]],
            'issues' => array_map(
                static fn(array $issue, int $index): array => [
                    'id' => ($reportId * 10) + $index,
                    'report_id' => $reportId,
                    'category_id' => $reportId,
                    'name' => 'Issue',
                    'status' => $issue['status'],
                    'control_status' => $issue['control_status'],
                    'has_image' => $issue['has_image'],
                    'defects' => [['description' => 'Defect']],
                ],
                $issues,
                array_keys($issues)
            ),
        ];
    }

    private function callAuthenticatedController(array $payload)
    {
        Services::resetSingle('request');
        Services::resetSingle('response');

        $request = Services::request();
        $request->setHeader('Content-Type', 'application/json');
        $request->setBody(json_encode($payload, JSON_THROW_ON_ERROR));
        $response = Services::response();

        $controller = new class extends ReportExportController {
            protected function checkToken()
            {
                return (object) ['user_id' => 1, 'organization_id' => 1];
            }
        };
        $controller->initController($request, $response, Services::logger());

        return $controller->excel();
    }
}