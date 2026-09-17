<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Excel export of a bill of quantities (simpleai.pdf, screen 3.2 "export to Excel").
 */
class QuoteExcelExportService
{
    /**
     * @param array $doc A document from QuoteDocumentService::quoteDocument()
     * @return array{path: string, file_name: string}
     */
    public function export(array $doc): array
    {
        $labels     = $doc['labels'];
        $withPrices = (bool) $doc['show_prices'];
        $symbol     = $doc['currency_symbol'];

        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle(mb_substr($labels['bill_of_quantities'], 0, 31));
        if ($doc['dir'] === 'rtl') {
            $sheet->setRightToLeft(true);
        }

        $columns = ['#', $labels['general'], $labels['item'], $labels['description'], $labels['qty'], $labels['unit']];
        if ($withPrices) {
            array_push($columns, $labels['unit_price'], $labels['discount'], $labels['line_total']);
        }
        $lastCol = chr(ord('A') + count($columns) - 1);

        // Header block
        $sheet->setCellValue('A1', $doc['title'] . ' ' . $doc['number']);
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);

        $meta = [
            [$labels['project'], (string) $doc['project']],
            [$labels['from'], (string) ($doc['contractor']['name'] ?? '')],
            [$labels['prepared_for'], (string) ($doc['client']['name'] ?? '')],
            [$labels['date'], (string) ($doc['date'] ?? '')],
        ];
        if (!empty($doc['client']['claim_number'])) {
            $meta[] = [$labels['claim_number'], (string) $doc['client']['claim_number']];
        }
        $row = 3;
        foreach ($meta as [$label, $value]) {
            $sheet->setCellValue("A{$row}", $label);
            $sheet->setCellValue("B{$row}", $value);
            $sheet->mergeCells("B{$row}:{$lastCol}{$row}");
            $sheet->getStyle("A{$row}")->getFont()->setBold(true);
            $row++;
        }
        $row++;

        // Table header
        $headerRow = $row;
        foreach ($columns as $i => $title) {
            $sheet->setCellValue(chr(ord('A') + $i) . $row, $title);
        }
        $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2AB252']],
        ]);
        $row++;

        foreach ($doc['items'] as $i => $item) {
            $group = trim(implode(' · ', array_filter([(string) ($item['room'] ?? ''), (string) ($item['element'] ?? '')])));
            $values = [$i + 1, $group, $item['name'], (string) ($item['description'] ?? ''), $item['qty'], $item['unit_label']];
            if ($withPrices) {
                array_push($values, $item['unit_price'], $item['discount_pct'] / 100, $item['line_total']);
            }
            foreach ($values as $c => $value) {
                $sheet->setCellValue(chr(ord('A') + $c) . $row, $value);
            }
            $row++;
        }
        $lastItemRow = $row - 1;

        $hasItems = $lastItemRow > $headerRow;
        if ($hasItems) {
            $sheet->getStyle("E" . ($headerRow + 1) . ":E{$lastItemRow}")->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle("D" . ($headerRow + 1) . ":D{$lastItemRow}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        }
        if ($withPrices && $hasItems) {
            $moneyFormat = '"' . $symbol . '"#,##0.00';
            $sheet->getStyle("G" . ($headerRow + 1) . ":G{$lastItemRow}")->getNumberFormat()->setFormatCode($moneyFormat);
            $sheet->getStyle("H" . ($headerRow + 1) . ":H{$lastItemRow}")->getNumberFormat()->setFormatCode('0%');
            $sheet->getStyle("I" . ($headerRow + 1) . ":I{$lastItemRow}")->getNumberFormat()->setFormatCode($moneyFormat);

            $row++;
            $totals = [
                [$labels['subtotal'], $doc['subtotal']],
                [$doc['tax_label'] . ' (' . rtrim(rtrim(number_format($doc['tax_rate'], 3), '0'), '.') . '%)', $doc['tax_amount']],
                [$labels['grand_total'], $doc['total']],
            ];
            foreach ($totals as $j => [$label, $value]) {
                $sheet->setCellValue("H{$row}", $label);
                $sheet->setCellValue("I{$row}", $value);
                $sheet->getStyle("I{$row}")->getNumberFormat()->setFormatCode($moneyFormat);
                $sheet->getStyle("H{$row}:I{$row}")->getFont()->setBold($j === 2);
                $row++;
            }
        }

        $sheet->getStyle("A{$headerRow}:{$lastCol}{$lastItemRow}")->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('E5E7EB');

        $widths = ['A' => 6, 'B' => 22, 'C' => 32, 'D' => 42, 'E' => 10, 'F' => 8, 'G' => 13, 'H' => 20, 'I' => 14];
        foreach ($widths as $col => $width) {
            if (ord($col) <= ord($lastCol)) {
                $sheet->getColumnDimension($col)->setWidth($width);
            }
        }
        $sheet->freezePane('A' . ($headerRow + 1));

        $safe     = preg_replace('/[^A-Za-z0-9\-_]/', '_', 'BOQ_' . ltrim((string) $doc['number'], '#') . ($withPrices ? '' : '_no_prices'));
        $fileName = $safe . '.xlsx';
        $path     = tempnam(sys_get_temp_dir(), 'boq_') . '.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return ['path' => $path, 'file_name' => $fileName];
    }
}
