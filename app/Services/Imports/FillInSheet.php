<?php

namespace App\Services\Imports;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** M04/M05: a workbook of the ID and the columns to fill in, one line per row or task, to be completed and uploaded back. */
class FillInSheet
{
    /**
     * Writes the workbook to a temporary file and returns its path. The caller removes the file. Every cell is text,
     * which keeps leading zeros and stops a value from being read as a formula.
     *
     * @param  list<string>  $columns
     * @param  iterable<int, array{id: string, values: array<string, string>}>  $rows
     */
    public function write(array $columns, iterable $rows): string
    {
        $book = new Spreadsheet;
        try {
            $sheet = $book->getActiveSheet()->setTitle('Fill in');
            foreach (['ID', ...$columns] as $index => $name) {
                $letter = Coordinate::stringFromColumnIndex($index + 1);
                $sheet->getStyle($letter.':'.$letter)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
                $sheet->setCellValueExplicit($letter.'1', $name, DataType::TYPE_STRING);
                $sheet->getStyle($letter.'1')->getFont()->setBold(true);
                $sheet->getColumnDimension($letter)->setWidth(max(14, min(40, mb_strlen($name) + 4)));
            }
            $number = 2;
            foreach ($rows as $row) {
                $sheet->setCellValueExplicit('A'.$number, $row['id'], DataType::TYPE_STRING);
                foreach ($columns as $index => $column) {
                    $value = $row['values'][$column] ?? '';
                    if ($value !== '') {
                        $sheet->setCellValueExplicit([$index + 2, $number], $value, DataType::TYPE_STRING);
                    }
                }
                $number++;
            }
            $sheet->freezePane('B2');
            $path = tempnam(sys_get_temp_dir(), 'fill-in-sheet-');
            (new Xlsx($book))->save($path);

            return $path;
        } finally {
            $book->disconnectWorksheets();
        }
    }
}
