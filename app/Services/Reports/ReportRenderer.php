<?php

namespace App\Services\Reports;

use App\Actions\Tasks\TaskProof;
use App\Models\Document;
use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ReportRenderer
{
    /** Longest edge, in pixels, of a proof thumbnail embedded in a PDF or Excel report. */
    private const PROOF_THUMBNAIL_EDGE = 320;

    /** Displayed height, in pixels, of a proof image inside an Excel cell. */
    private const EXCEL_IMAGE_HEIGHT = 90;

    public function __construct(private TaskProof $proof) {}

    public function render(array $snapshot, string $kind): string
    {
        return match ($kind) {
            'csv' => $this->renderCsv($snapshot),
            'xlsx' => $this->renderXlsx($this->withEmbeddedProofImages($snapshot)),
            default => $this->renderPdf($this->withEmbeddedProofImages($snapshot)),
        };
    }

    /** Plain-text data only: proof images cannot live in a CSV, so each one is listed by its protected link. */
    private function renderCsv(array $snapshot): string
    {
        $columns = $snapshot['columns'];
        $stream = fopen('php://temp', 'w+');
        fputcsv($stream, [...array_values($columns), 'Snapshot (UTC)'], escape: '');
        foreach ($snapshot['rows'] as $row) {
            $values = [];
            foreach (array_keys($columns) as $column) {
                $value = $row[$column] ?? '';
                $values[] = $this->csv(is_array($value) ? implode("\n", array_column($value, 'url')) : $value);
            }
            fputcsv($stream, [...$values, $snapshot['as_of']], escape: '');
        }
        rewind($stream);
        $bytes = stream_get_contents($stream);
        fclose($stream);

        return $bytes;
    }

    /** Every value is written as text so nothing is evaluated as a formula; each proof image gets its own column. */
    private function renderXlsx(array $snapshot): string
    {
        $proofColumns = isset($snapshot['columns']['proof_images'])
            ? max([1, ...array_map(fn (array $row): int => count($row['proof_images'] ?? []), $snapshot['rows'])])
            : 0;
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Report');

        $headers = [];
        foreach ($snapshot['columns'] as $key => $label) {
            if ($key === 'proof_images') {
                for ($slot = 1; $slot <= $proofColumns; $slot++) {
                    $headers[] = ['label' => 'Proof image '.$slot, 'proof' => true];
                }

                continue;
            }
            $headers[] = ['label' => $label, 'proof' => false];
        }
        $headers[] = ['label' => 'Snapshot (UTC)', 'proof' => false];
        foreach ($headers as $index => $header) {
            $column = Coordinate::stringFromColumnIndex($index + 1);
            $sheet->setCellValueExplicit($column.'1', $header['label'], DataType::TYPE_STRING);
            if ($header['proof']) {
                $sheet->getColumnDimension($column)->setWidth(20);
            } else {
                $sheet->getColumnDimension($column)->setAutoSize(true);
            }
        }
        $sheet->getStyle('A1:'.Coordinate::stringFromColumnIndex(count($headers)).'1')->getFont()->setBold(true);
        $sheet->freezePane('A2');

        foreach ($snapshot['rows'] as $rowIndex => $row) {
            $line = $rowIndex + 2;
            $columnIndex = 1;
            foreach (array_keys($snapshot['columns']) as $key) {
                if ($key !== 'proof_images') {
                    $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($columnIndex++).$line, (string) ($row[$key] ?? ''), DataType::TYPE_STRING);

                    continue;
                }
                $images = array_values($row['proof_images'] ?? []);
                for ($slot = 0; $slot < $proofColumns; $slot++) {
                    $cell = Coordinate::stringFromColumnIndex($columnIndex++).$line;
                    if (! isset($images[$slot])) {
                        continue;
                    }
                    if (! $this->placeExcelImage($sheet, $cell, $images[$slot])) {
                        $sheet->setCellValueExplicit($cell, $images[$slot]['label'].' (unavailable)', DataType::TYPE_STRING);
                    }
                }
                if ($images !== []) {
                    $sheet->getRowDimension($line)->setRowHeight((self::EXCEL_IMAGE_HEIGHT + 8) * 0.75);
                }
            }
            $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($columnIndex).$line, (string) $snapshot['as_of'], DataType::TYPE_STRING);
        }

        ob_start();
        (new Xlsx($spreadsheet))->save('php://output');
        $spreadsheet->disconnectWorksheets();

        return (string) ob_get_clean();
    }

    /** @param array{label: string, thumbnail?: ?string} $image */
    private function placeExcelImage(Worksheet $sheet, string $cell, array $image): bool
    {
        if (empty($image['thumbnail']) || ! function_exists('imagecreatefromstring')) {
            return false;
        }
        try {
            $drawing = MemoryDrawing::fromString($image['thumbnail']);
        } catch (\Throwable) {
            return false;
        }
        $drawing->setName($image['label'])->setDescription($image['label']);
        $drawing->setHeight(self::EXCEL_IMAGE_HEIGHT);
        $drawing->setOffsetX(4)->setOffsetY(4);
        $drawing->setCoordinates($cell);
        $drawing->setWorksheet($sheet);

        return true;
    }

    private function renderPdf(array $snapshot): string
    {
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setAllowedProtocols(['data://']);
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('reports.tasks', compact('snapshot'))->render());
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();

        return $pdf->output();
    }

    /**
     * Adds a downscaled JPEG `thumbnail` to every proof image so files show the pictures instead of links.
     * Images that cannot be read are kept with a null `thumbnail` and shown by their label.
     *
     * @param  array{columns: array<string, string>, rows: list<array<string, mixed>>}  $snapshot
     * @return array{columns: array<string, string>, rows: list<array<string, mixed>>}
     */
    private function withEmbeddedProofImages(array $snapshot): array
    {
        if (! isset($snapshot['columns']['proof_images'])) {
            return $snapshot;
        }
        $references = collect($snapshot['rows'])->pluck('proof_images')->flatten(1)->pluck('document')->filter()->unique()->values();
        $documents = $references->chunk(1000)->flatMap(fn ($chunk) => Document::query()
            ->where('owner_type', 'task')
            ->where('document_type_code', 'proof_image')
            ->whereIn('scan_status', Document::CLEARED_SCANS)
            ->whereIn('public_id', $chunk->all())
            ->get())
            ->keyBy('public_id');
        foreach ($snapshot['rows'] as $rowIndex => $row) {
            foreach ($row['proof_images'] ?? [] as $imageIndex => $image) {
                $document = $documents->get($image['document'] ?? null);
                $snapshot['rows'][$rowIndex]['proof_images'][$imageIndex]['thumbnail'] = $document ? $this->proofThumbnail($document) : null;
            }
        }

        return $snapshot;
    }

    /** Returns the proof as a small JPEG, or null when it cannot be read. */
    private function proofThumbnail(Document $document): ?string
    {
        try {
            $bytes = $this->proof->bytes($document);
        } catch (\Throwable) {
            return null;
        }
        if (! function_exists('imagecreatefromstring')) {
            return $bytes;
        }
        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            return null;
        }
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, self::PROOF_THUMBNAIL_EDGE / max($width, $height));
        $thumbnail = imagescale($source, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        if ($thumbnail === false) {
            return null;
        }
        ob_start();
        imagejpeg($thumbnail, null, 75);

        return (string) ob_get_clean();
    }

    private function csv(mixed $value): string
    {
        $value = (string) $value;

        return preg_match('/^[\s]*[=+@\-\t\r\n]/u', $value) ? "'".$value : $value;
    }
}
