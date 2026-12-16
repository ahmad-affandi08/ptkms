<?php

namespace App\Support;

use App\Models\Setting;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Laporan tabel dalam Excel (.xlsx) yang rapi: kop perusahaan, judul, periode, header tebal, angka sungguhan (bukan teks) berformat ribuan,
 * baris kelompok dan total, panel header dibekukan, dan siap cetak A4 selebar halaman.
 *
 * @phpstan-type ReportData array{title: string, meta?: array<string, string>, columns: array<int, array<int, mixed>>, rows: array<int, array{type?: string, cells: array<int, mixed>}>, landscape?: bool, note?: string}
 *
 * Kolom: [judul, rata (left|right|center), lebar Excel, lebar PDF persen, desimal angka]. Jenis baris: row, sub, group, total, grand.
 */
final class ReportXlsx
{
    private static function format(int $decimals): string
    {
        $n = $decimals > 0 ? '#,##0.'.str_repeat('0', $decimals) : '#,##0';

        return "$n;($n);\"–\"";
    }

    /** @param ReportData $report */
    public static function render(array $report): string
    {
        $company = Setting::get();
        $cols = $report['columns'];
        $last = Coordinate::stringFromColumnIndex(count($cols));
        $book = new Spreadsheet;
        $book->getProperties()->setCreator($company['company_name'] ?? 'KMS')->setTitle($report['title']);
        $sheet = $book->getActiveSheet()->setTitle(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $report['title']) ?? 'Laporan', 0, 31));
        $sheet->setShowGridlines(false);
        $sheet->getDefaultRowDimension()->setRowHeight(17);
        $book->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);

        foreach ($cols as $i => $c) {
            $sheet->getColumnDimensionByColumn($i + 1)->setWidth((float) ($c[2] ?? 16));
        }

        $row = 1;
        $sheet->setCellValue("A$row", $company['company_name'] ?? 'PT Kanda Medical Solutions Indonesia');
        $sheet->getStyle("A$row")->getFont()->setBold(true)->setSize(13);
        $row++;
        $address = trim((string) preg_replace('/,?\s*\n\s*/', ', ', (string) ($company['address'] ?? '')));
        $address !== '' && $sheet->setCellValue('A'.$row++, $address);
        $sheet->getStyle('A2:A3')->getFont()->setSize(9)->getColor()->setRGB('555555');
        $row++;
        $sheet->setCellValue("A$row", mb_strtoupper($report['title']));
        $sheet->getStyle("A$row")->getFont()->setBold(true)->setSize(14);
        $row++;
        foreach ($report['meta'] ?? [] as $label => $value) {
            $sheet->setCellValue("A$row", "$label: $value");
            $row++;
        }
        $sheet->getStyle('A'.($row - count($report['meta'] ?? [])).':A'.($row - 1))->getFont()->setSize(10);
        $row++;

        $head = $row;
        foreach ($cols as $i => $c) {
            $sheet->setCellValue([$i + 1, $row], $c[0]);
        }
        $sheet->getStyle("A$row:$last$row")->applyFromArray([
            'font' => ['bold' => true], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EEEEEE']],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_MEDIUM], 'bottom' => ['borderStyle' => Border::BORDER_THIN]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(22);
        foreach ($cols as $i => $c) {
            $sheet->getStyle([$i + 1, $row])->getAlignment()->setHorizontal(self::align((string) ($c[1] ?? 'left')));
        }
        $sheet->freezePane('A'.($row + 1));
        $row++;

        foreach ($report['rows'] as $line) {
            $type = $line['type'] ?? 'row';
            $range = "A$row:$last$row";
            if ($type === 'group') {
                $sheet->setCellValue("A$row", mb_strtoupper((string) $line['cells'][0]));
                $sheet->getStyle($range)->applyFromArray(['font' => ['bold' => true], 'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN]]]);
                $row++;

                continue;
            }
            foreach ($cols as $i => $c) {
                $v = $line['cells'][$i] ?? null;
                $cell = $sheet->getCell([$i + 1, $row]);
                if (is_numeric($v) && ($c[1] ?? 'left') === 'right') {
                    $cell->setValue((float) $v);
                    $cell->getStyle()->getNumberFormat()->setFormatCode(self::format((int) ($c[4] ?? 0)));
                } elseif ($v !== null && $v !== '') {
                    $cell->setValueExplicit((string) $v, 's');
                }
                $cell->getStyle()->getAlignment()->setHorizontal(self::align((string) ($c[1] ?? 'left')))->setVertical(Alignment::VERTICAL_TOP);
            }
            $type === 'sub' && $sheet->getStyle("A$row")->getAlignment()->setIndent(2);
            $border = ['borderStyle' => Border::BORDER_HAIR, 'color' => ['rgb' => '999999']];
            $style = ['borders' => ['bottom' => $border]];
            if ($type === 'total') {
                $style = ['font' => ['bold' => true], 'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN], 'bottom' => ['borderStyle' => Border::BORDER_THIN]]];
            } elseif ($type === 'grand') {
                $style = ['font' => ['bold' => true, 'size' => 11], 'borders' => ['top' => ['borderStyle' => Border::BORDER_MEDIUM], 'bottom' => ['borderStyle' => Border::BORDER_DOUBLE]]];
            }
            $sheet->getStyle($range)->applyFromArray($style);
            $row++;
        }

        if (! empty($report['note'])) {
            $row++;
            $sheet->setCellValue("A$row", $report['note']);
            $sheet->getStyle("A$row")->getFont()->setItalic(true)->setSize(9);
        }

        $setup = $sheet->getPageSetup();
        $setup->setPaperSize(PageSetup::PAPERSIZE_A4)->setOrientation(($report['landscape'] ?? false) ? PageSetup::ORIENTATION_LANDSCAPE : PageSetup::ORIENTATION_PORTRAIT)
            ->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd($head, $head);
        $sheet->getPageSetup()->setFitToPage(true);
        $sheet->getPageMargins()->setLeft(0.4)->setRight(0.4)->setTop(0.5)->setBottom(0.6);
        // Tanggal ditulis langsung (bukan kode &D Excel yang mengikuti format lokal pembaca, mis. AS), sama dengan PDF.
        $sheet->getHeaderFooter()->setOddFooter('&L&9Dicetak '.Biz::now()->translatedFormat('d F Y H:i').'&R&9Halaman &P dari &N');

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        (new Xlsx($book))->save($path);
        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }

    private static function align(string $a): string
    {
        return ['right' => Alignment::HORIZONTAL_RIGHT, 'center' => Alignment::HORIZONTAL_CENTER][$a] ?? Alignment::HORIZONTAL_LEFT;
    }
}
