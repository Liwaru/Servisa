<?php

namespace App\Services;

use App\Support\OrderDisplay;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;

class OwnerReportExport
{
    public function write(string $format, string $path, array $data, OwnerReportService $service): void
    {
        $type = $data['type'];
        $title = $data['title'];
        $columns = $service->columns($type);
        $printed = now('Asia/Jakarta')->locale('id')->translatedFormat('j F Y H:i').' WIB';
        if ($format === 'xlsx') {
            $book = new Spreadsheet;
            try {
                $sheet = $book->getActiveSheet()->setTitle($title);
                $line = 1;
                foreach (['SERVISA — '.$title, $data['filter']->label(), 'Dicetak: '.$printed, 'Pencarian: '.($data['filter']->search ?: 'Semua')] as $text) {
                    $sheet->setCellValueExplicit('A'.$line++, $text, DataType::TYPE_STRING);
                }
                foreach ($data['summary'] as $label => $value) {
                    $sheet->setCellValueExplicit('A'.$line, $label, DataType::TYPE_STRING);
                    $sheet->setCellValue('B'.$line, $value);
                    if ($service->moneyMetric($label)) {
                        $sheet->getStyle('B'.$line)->getNumberFormat()->setFormatCode('"Rp" #,##0.00');
                    }
                    $line++;
                }
                $line++;
                $header = $line;
                $sheet->fromArray($columns, null, 'A'.$line++);
                foreach ($data['rows'] as $row) {
                    foreach ($service->cells($type, $row) as $index => $value) {
                        $cell = Coordinate::stringFromColumnIndex($index + 1).$line;
                        // Explicit string prevents spreadsheet formula injection from customer text.
                        $sheet->setCellValueExplicit($cell, $value, is_int($value) || is_float($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
                        if ($index === $service->moneyColumn($type)) {
                            $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('"Rp" #,##0.00');
                        }
                    }
                    $line++;
                }
                if ($data['rows']->isEmpty()) {
                    $sheet->setCellValue('A'.$line++, 'Tidak ada data pada periode ini.');
                }
                $last = Coordinate::stringFromColumnIndex(count($columns));
                $sheet->getStyle('A1:'.$last.'1')->getFont()->setBold(true)->setSize(16);
                $sheet->getStyle('A'.$header.':'.$last.$header)->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
                $sheet->getStyle('A'.$header.':'.$last.$header)->getFill()->setFillType('solid')->getStartColor()->setARGB('FF132B4B');
                $sheet->getStyle('A'.$header.':'.$last.$line)->getAlignment()->setWrapText(true)->setVertical('top');
                foreach (range(1, count($columns)) as $index) {
                    $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index))->setWidth($index === 4 ? 32 : 24);
                }
                $sheet->freezePane('A'.($header + 1));
                $sheet->setAutoFilter('A'.$header.':'.$last.max($header, $line - 1));
                (new Xlsx($book))->save($path);
            } finally {
                $book->disconnectWorksheets();
            }

            return;
        }
        $previousEscaping = Settings::isOutputEscapingEnabled();
        Settings::setOutputEscapingEnabled(true);
        try {
            $word = new PhpWord;
            $word->setDefaultFontName('Arial');
            $word->setDefaultFontSize(9);
            $section = $word->addSection(['orientation' => 'landscape', 'paperSize' => 'A4', 'marginTop' => 700, 'marginBottom' => 700, 'marginLeft' => 600, 'marginRight' => 600]);
            $section->addImage(public_path('images/logo-servisa.png'), ['width' => 38, 'height' => 38]);
            $section->addText('SERVISA — '.$title, ['bold' => true, 'size' => 18, 'color' => '132B4B']);
            $section->addText($data['filter']->label());
            $section->addText('Dicetak: '.$printed.' | Pencarian: '.($data['filter']->search ?: 'Semua'));
            foreach ($data['summary'] as $label => $value) {
                $section->addText($label.': '.($service->moneyMetric($label) ? OrderDisplay::money($value) : number_format($value, 0, ',', '.')), ['bold' => true]);
            }
            $table = $section->addTable(['borderSize' => 4, 'borderColor' => 'D7DFE9', 'cellMargin' => 70, 'layout' => 'fixed']);
            $width = (int) floor(15500 / count($columns));
            $table->addRow(null, ['tblHeader' => true]);
            foreach ($columns as $column) {
                $table->addCell($width, ['bgColor' => '132B4B'])->addText($column, ['bold' => true, 'color' => 'FFFFFF']);
            }
            foreach ($data['rows'] as $row) {
                $table->addRow(null, ['cantSplit' => true]);
                foreach ($service->cells($type, $row) as $index => $value) {
                    $table->addCell($width)->addText($index === $service->moneyColumn($type) ? OrderDisplay::money($value) : (string) $value);
                }
            }
            if ($data['rows']->isEmpty()) {
                $section->addText('Tidak ada data pada periode ini.');
            }
            $section->addFooter()->addPreserveText('Servisa • Laporan internal pemilik | Halaman {PAGE} dari {NUMPAGES}', ['size' => 8, 'color' => '66758B']);
            IOFactory::createWriter($word, 'Word2007')->save($path);
        } finally {
            Settings::setOutputEscapingEnabled($previousEscaping);
        }
    }
}
