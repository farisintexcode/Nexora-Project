<?php

namespace App\Services\Tasks;

use Illuminate\Support\Facades\Process;

/** M06 / UI23: local OCR before watermarking. Suggestions always require confirmation. */
class TaskNumberScanner
{
    /** @return array{status: string, detected: ?string, candidates: array<int, string>} */
    public function scan(string $raster, string $kind): array
    {
        $unavailable = ['status' => 'unavailable', 'detected' => null, 'candidates' => []];
        $binary = config('task_execution.ocr_binary');
        if (! $binary) {
            return $unavailable;
        }
        $path = tempnam(sys_get_temp_dir(), 'nexora-ocr-');
        try {
            file_put_contents($path, $raster);
            $result = Process::timeout(15)->env(['OMP_THREAD_LIMIT' => '1'])->run([$binary, $path, 'stdout', '-l', 'eng', '--psm', '11']);
            if (! $result->successful() || strlen($result->output()) > 32768) {
                return $unavailable;
            }

            return $this->parse($result->output(), $kind);
        } catch (\Throwable) {
            return $unavailable;
        } finally {
            @unlink($path);
        }
    }

    /** @return array{status: string, detected: ?string, candidates: array<int, string>} */
    public function parse(string $text, string $kind): array
    {
        $label = $kind === 'permit' ? 'permit' : 'meter';
        preg_match_all('/(?:'.$label.'\s*(?:number|no\.?|id)?|nombor\s+'.$label.')\s*[:#-]?\s*([A-Za-z0-9][A-Za-z0-9._\/-]{0,99})/i', $text, $matches);
        $candidates = array_values(array_unique(array_filter($matches[1], fn (string $value): bool => ! in_array(strtolower($value), ['number', 'no', 'id', 'meter', 'permit'], true))));
        if (! $candidates) {
            preg_match_all('/(?<![A-Za-z0-9])[A-Za-z0-9][A-Za-z0-9._\/-]{2,99}(?![A-Za-z0-9])/', $text, $matches);
            $candidates = array_values(array_unique(array_filter($matches[0], fn (string $value): bool => (bool) preg_match('/[0-9]/', $value))));
        }
        $candidates = array_slice($candidates, 0, 5);

        return ['status' => $candidates ? 'detected' : 'unreadable', 'detected' => count($candidates) === 1 ? $candidates[0] : null, 'candidates' => $candidates];
    }
}
