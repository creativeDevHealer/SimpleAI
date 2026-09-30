<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ReportExcelExportService
{
    private const LAST_COLUMN = 'P';

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? \Config\Database::connect();
    }

    /**
     * @param array<int, array<string, mixed>> $reports
     * @return array{path: string, file_name: string}
     */
    public function export(array $reports, ?int $assignedUserId = null): array
    {
        $spreadsheet = $this->buildWorkbook($this->loadBundles($reports, $assignedUserId));
        $temporaryPath = tempnam(WRITEPATH . 'cache', 'xlsx_');
        if ($temporaryPath === false) {
            throw new \RuntimeException('Unable to create export file');
        }

        try {
            (new Xlsx($spreadsheet))->save($temporaryPath);
        } catch (\Throwable $error) {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
            throw $error;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        return [
            'path' => $temporaryPath,
            'file_name' => count($reports) === 1
                ? $this->safeFileName($reports[0]['file_name'] ?? $reports[0]['title'] ?? 'report') . '.xlsx'
                : 'reports_export_' . date('Y-m-d_H-i') . '.xlsx',
        ];
    }

    /**
     * @param array<int, array{report: array<string, mixed>, categories: array<int, array<string, mixed>>, issues: array<int, array<string, mixed>>}> $bundles
     */
    public function buildWorkbook(array $bundles): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Reports Export');
        $sheet->setRightToLeft(false);
        $sheet->setShowGridlines(false);

        $sheet->mergeCells('A1:' . self::LAST_COLUMN . '1');
        $sheet->setCellValue('A1', 'Inspection Reports Export');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 18, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '176B3A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(30);

        $sheet->mergeCells('A2:' . self::LAST_COLUMN . '2');
        $sheet->setCellValue('A2', 'Generated on ' . date('d/m/Y H:i'));
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $row = 4;
        foreach ($bundles as $bundle) {
            $row = $this->writeReportSection($sheet, $row, $bundle);
            $row += 2;
        }
        if (count($bundles) > 1) {
            $row = $this->writeAggregateSummary($sheet, $row, $bundles);
        }

        $widths = [12, 22, 28, 38, 22, 34, 12, 14, 14, 12, 14, 12, 12, 14, 16, 18];
        foreach ($widths as $index => $width) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index + 1))->setWidth($width);
        }
        $sheet->getStyle('A1:' . self::LAST_COLUMN . max(1, $row))->getAlignment()
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(true);
        $sheet->freezePane('A3');
        $sheet->setSelectedCell('A1');

        return $spreadsheet;
    }

    /**
     * @param array<int, array<string, mixed>> $reports
     * @return array<int, array{report: array<string, mixed>, categories: array<int, array<string, mixed>>, issues: array<int, array<string, mixed>>}>
     */
    private function loadBundles(array $reports, ?int $assignedUserId): array
    {
        $reportIds = array_values(array_map(static fn(array $report): int => (int) $report['id'], $reports));
        if ($reportIds === []) {
            return [];
        }

        $categories = $this->db->table('report_categories')
            ->select('id, report_id, name, display_order')
            ->whereIn('report_id', $reportIds)
            ->where('deleted_at', null)
            ->orderBy('report_id', 'ASC')
            ->orderBy('display_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()->getResultArray();

        $issuesBuilder = $this->db->table('report_issues')
            ->select('report_issues.id, report_issues.report_id, report_issues.category_id, report_issues.name, report_issues.recommendation, report_issues.location, report_issues.status, report_issues.control_status, report_issues.display_order')
            ->join('report_categories', 'report_categories.id = report_issues.category_id AND report_categories.deleted_at IS NULL', 'inner')
            ->whereIn('report_issues.report_id', $reportIds)
            ->where('report_issues.deleted_at', null);
        if ($assignedUserId !== null) {
            $issuesBuilder->where('report_issues.assigned_user_id', $assignedUserId);
        }
        $issues = $issuesBuilder
            ->orderBy('report_issues.report_id', 'ASC')
            ->orderBy('report_categories.display_order', 'ASC')
            ->orderBy('report_categories.id', 'ASC')
            ->orderBy('report_issues.display_order', 'ASC')
            ->orderBy('report_issues.id', 'ASC')
            ->get()->getResultArray();

        $issueIds = array_values(array_map(static fn(array $issue): int => (int) $issue['id'], $issues));
        $defects = [];
        $imageCounts = [];
        if ($issueIds !== []) {
            $defects = $this->db->table('issue_defects')
                ->select('id, issue_id, description')
                ->whereIn('issue_id', $issueIds)
                ->where('deleted_at', null)
                ->orderBy('issue_id', 'ASC')
                ->orderBy('id', 'ASC')
                ->get()->getResultArray();

            $imageRows = $this->db->table('issue_images')
                ->select('issue_id, COUNT(*) AS image_count', false)
                ->whereIn('issue_id', $issueIds)
                ->where('deleted_at', null)
                ->groupBy('issue_id')
                ->get()->getResultArray();
            foreach ($imageRows as $imageRow) {
                $imageCounts[(int) $imageRow['issue_id']] = (int) $imageRow['image_count'];
            }
        }

        $categoriesByReport = [];
        foreach ($categories as $category) {
            $categoriesByReport[(int) $category['report_id']][] = $category;
        }
        $defectsByIssue = [];
        foreach ($defects as $defect) {
            $defectsByIssue[(int) $defect['issue_id']][] = $defect;
        }
        $issuesByReport = [];
        foreach ($issues as $issue) {
            $issue['defects'] = $defectsByIssue[(int) $issue['id']] ?? [];
            $issue['has_image'] = ($imageCounts[(int) $issue['id']] ?? 0) > 0;
            $issuesByReport[(int) $issue['report_id']][] = $issue;
        }

        return array_map(static function (array $report) use ($categoriesByReport, $issuesByReport): array {
            $reportId = (int) $report['id'];
            return [
                'report' => $report,
                'categories' => $categoriesByReport[$reportId] ?? [],
                'issues' => $issuesByReport[$reportId] ?? [],
            ];
        }, $reports);
    }

    /**
     * @param array{report: array<string, mixed>, categories: array<int, array<string, mixed>>, issues: array<int, array<string, mixed>>} $bundle
     */
    private function writeReportSection($sheet, int $row, array $bundle): int
    {
        $report = $bundle['report'];
        $sectionStart = $row;
        $sheet->mergeCells("A{$row}:" . self::LAST_COLUMN . $row);
        $sheet->setCellValue("A{$row}", $report['file_name'] ?? $report['title'] ?? 'Inspection Report');
        $sheet->getStyle("A{$row}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '238A4B']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT],
        ]);
        $row++;

        $metadata = [
            'File Name' => $report['file_name'] ?? '',
            'Client Name' => $report['client_name'] ?? '',
            'Address' => $report['address'] ?? '',
            'Visit Date' => $this->formatDate($report['visit_date'] ?? null),
        ];
        $column = 1;
        foreach ($metadata as $label => $value) {
            $labelColumn = Coordinate::stringFromColumnIndex($column);
            $valueColumn = Coordinate::stringFromColumnIndex($column + 1);
            $sheet->setCellValue("{$labelColumn}{$row}", $label);
            $sheet->setCellValue("{$valueColumn}{$row}", $value);
            $sheet->getStyle("{$labelColumn}{$row}")->getFont()->setBold(true);
            $column += 4;
        }
        $row += 2;

        $headers = [
            'Item',
            'Category',
            'Issue',
            'Defect',
            'Location',
            'Recommendation',
            'Image',
            'Not Displayed',
            'Not Relevant',
            'Handled',
            'Not Handled',
            'In Progress',
            'Valid',
            'Invalid',
            'Needs Improvement',
            'Not Relevant (Control)',
        ];
        $headerRow = $row;
        $sheet->fromArray($headers, null, "A{$row}");
        $sheet->getStyle("A{$row}:" . self::LAST_COLUMN . $row)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '334155']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
        ]);
        $row++;

        $categories = $bundle['categories'];
        $categoryNumbers = [];
        foreach ($categories as $index => $category) {
            $categoryNumbers[(int) $category['id']] = $index + 1;
        }
        $categoryIssueCounters = [];
        $statusCounts = array_fill_keys(['not-display', 'not-relevant', 'handled', 'not-handled', 'in-progress'], 0);
        $controlCounts = array_fill_keys(['valid', 'invalid', 'needs-improvement', 'not-relevant'], 0);
        $issuesWithImages = 0;

        foreach ($bundle['issues'] as $issue) {
            $categoryId = (int) ($issue['category_id'] ?? 0);
            $categoryNumber = $categoryNumbers[$categoryId] ?? 0;
            $categoryIssueCounters[$categoryId] = ($categoryIssueCounters[$categoryId] ?? 0) + 1;
            $issueNumber = ($categoryNumber ?: 1) . '.' . $categoryIssueCounters[$categoryId];
            $categoryName = $this->findCategoryName($categories, $categoryId);
            $defects = $issue['defects'] ?: [['description' => '']];

            $status = $this->normalizeStatus((string) ($issue['status'] ?? 'not-handled'));
            $controlStatus = (string) ($issue['control_status'] ?? 'valid');
            if (isset($statusCounts[$status])) {
                $statusCounts[$status]++;
            }
            if (isset($controlCounts[$controlStatus])) {
                $controlCounts[$controlStatus]++;
            }
            if (!empty($issue['has_image'])) {
                $issuesWithImages++;
            }

            foreach ($defects as $defectIndex => $defect) {
                $itemNumber = $issueNumber . '.' . ($defectIndex + 1);
                $values = [
                    $itemNumber,
                    $categoryName,
                    $issue['name'] ?? '',
                    $defect['description'] ?? '',
                    $issue['location'] ?? '',
                    $issue['recommendation'] ?? '',
                    !empty($issue['has_image']) ? 'Yes' : 'No',
                    $status === 'not-display' ? 'Yes' : '',
                    $status === 'not-relevant' ? 'Yes' : '',
                    $status === 'handled' ? 'Yes' : '',
                    $status === 'not-handled' ? 'Yes' : '',
                    $status === 'in-progress' ? 'Yes' : '',
                    $controlStatus === 'valid' ? 'Yes' : '',
                    $controlStatus === 'invalid' ? 'Yes' : '',
                    $controlStatus === 'needs-improvement' ? 'Yes' : '',
                    $controlStatus === 'not-relevant' ? 'Yes' : '',
                ];
                $sheet->fromArray($values, null, "A{$row}");
                $sheet->getStyle("A{$row}:" . self::LAST_COLUMN . $row)->getBorders()->getAllBorders()
                    ->setBorderStyle(Border::BORDER_HAIR)
                    ->getColor()->setRGB('D7DEE7');
                $sheet->getStyle("A{$row}:A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("G{$row}:" . self::LAST_COLUMN . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $row++;
            }
        }

        if ($bundle['issues'] === []) {
            $sheet->mergeCells("A{$row}:" . self::LAST_COLUMN . $row);
            $sheet->setCellValue("A{$row}", 'No issues to display');
            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $row++;
        }

        $totalIssues = count($bundle['issues']);
        $totalValues = ['', '', '', '', '', 'Total', $issuesWithImages];
        $percentageValues = ['', '', '', '', '', 'Percentage', $totalIssues > 0 ? $issuesWithImages / $totalIssues : 0];
        foreach (['not-display', 'not-relevant', 'handled', 'not-handled', 'in-progress'] as $status) {
            $totalValues[] = $statusCounts[$status];
            $percentageValues[] = $totalIssues > 0 ? $statusCounts[$status] / $totalIssues : 0;
        }
        foreach (['valid', 'invalid', 'needs-improvement', 'not-relevant'] as $status) {
            $totalValues[] = $controlCounts[$status];
            $percentageValues[] = $totalIssues > 0 ? $controlCounts[$status] / $totalIssues : 0;
        }

        $sheet->fromArray($totalValues, null, "A{$row}");
        $sheet->getStyle("A{$row}:" . self::LAST_COLUMN . $row)->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']],
        ]);
        $row++;
        $sheet->fromArray($percentageValues, null, "A{$row}");
        $sheet->getStyle("A{$row}:" . self::LAST_COLUMN . $row)->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F0FDF4']],
        ]);
        $sheet->getStyle("G{$row}:" . self::LAST_COLUMN . $row)->getNumberFormat()->setFormatCode('0%');
        $sheet->getStyle("F" . ($row - 1) . ':' . self::LAST_COLUMN . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->getStyle("A{$sectionStart}:" . self::LAST_COLUMN . $row)->getBorders()->getOutline()
            ->setBorderStyle(Border::BORDER_MEDIUM)
            ->getColor()->setRGB('238A4B');
        $sheet->getRowDimension($headerRow)->setRowHeight(34);

        return $row + 1;
    }

    /**
     * @param array<int, array{report: array<string, mixed>, categories: array<int, array<string, mixed>>, issues: array<int, array<string, mixed>>}> $bundles
     */
    private function writeAggregateSummary($sheet, int $row, array $bundles): int
    {
        $summaryStart = $row;
        $statusCounts = array_fill_keys(['not-display', 'not-relevant', 'handled', 'not-handled', 'in-progress'], 0);
        $controlCounts = array_fill_keys(['valid', 'invalid', 'needs-improvement', 'not-relevant'], 0);
        $issuesWithImages = 0;
        $totalIssues = 0;

        foreach ($bundles as $bundle) {
            foreach ($bundle['issues'] as $issue) {
                $totalIssues++;
                $status = $this->normalizeStatus((string) ($issue['status'] ?? 'not-handled'));
                $controlStatus = (string) ($issue['control_status'] ?? 'valid');
                if (isset($statusCounts[$status])) {
                    $statusCounts[$status]++;
                }
                if (isset($controlCounts[$controlStatus])) {
                    $controlCounts[$controlStatus]++;
                }
                if (!empty($issue['has_image'])) {
                    $issuesWithImages++;
                }
            }
        }

        $sheet->mergeCells("A{$row}:" . self::LAST_COLUMN . $row);
        $sheet->setCellValue("A{$row}", 'All Reports Summary');
        $sheet->getStyle("A{$row}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F766E']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $row++;

        $summaryHeaders = [
            '', '', '', '', '', 'Metric', 'Image', 'Not Displayed', 'Not Relevant',
            'Handled', 'Not Handled', 'In Progress', 'Valid', 'Invalid', 'Needs Improvement',
            'Not Relevant (Control)',
        ];
        $sheet->fromArray($summaryHeaders, null, "A{$row}");
        $sheet->getStyle("F{$row}:" . self::LAST_COLUMN . $row)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '334155']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $row++;

        $totalValues = ['', '', '', '', '', 'Total', $issuesWithImages];
        $percentageValues = ['', '', '', '', '', 'Percentage', $totalIssues > 0 ? $issuesWithImages / $totalIssues : 0];
        foreach (['not-display', 'not-relevant', 'handled', 'not-handled', 'in-progress'] as $status) {
            $totalValues[] = $statusCounts[$status];
            $percentageValues[] = $totalIssues > 0 ? $statusCounts[$status] / $totalIssues : 0;
        }
        foreach (['valid', 'invalid', 'needs-improvement', 'not-relevant'] as $status) {
            $totalValues[] = $controlCounts[$status];
            $percentageValues[] = $totalIssues > 0 ? $controlCounts[$status] / $totalIssues : 0;
        }

        $sheet->fromArray($totalValues, null, "A{$row}");
        $sheet->getStyle("F{$row}:" . self::LAST_COLUMN . $row)->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'CCFBF1']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $row++;
        $sheet->fromArray($percentageValues, null, "A{$row}");
        $sheet->getStyle("F{$row}:" . self::LAST_COLUMN . $row)->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F0FDFA']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $sheet->getStyle("G{$row}:" . self::LAST_COLUMN . $row)->getNumberFormat()->setFormatCode('0%');
        $sheet->getStyle("A{$summaryStart}:" . self::LAST_COLUMN . $row)->getBorders()->getOutline()
            ->setBorderStyle(Border::BORDER_MEDIUM)
            ->getColor()->setRGB('0F766E');

        return $row + 1;
    }

    /** @param array<int, array<string, mixed>> $categories */
    private function findCategoryName(array $categories, int $categoryId): string
    {
        foreach ($categories as $category) {
            if ((int) $category['id'] === $categoryId) {
                return (string) ($category['name'] ?? '');
            }
        }
        return '';
    }

    private function normalizeStatus(string $status): string
    {
        return $status === 'completed' ? 'handled' : $status;
    }

    private function formatDate($value): string
    {
        if (!$value) {
            return '';
        }
        $timestamp = strtotime((string) $value);
        return $timestamp ? date('d/m/Y', $timestamp) : (string) $value;
    }

    private function safeFileName(string $value): string
    {
        $value = trim((string) preg_replace('/[^a-zA-Z0-9\x{0590}-\x{05FF}_\-]+/u', '_', $value), '_');
        return $value !== '' ? mb_substr($value, 0, 80) : 'report';
    }
}
