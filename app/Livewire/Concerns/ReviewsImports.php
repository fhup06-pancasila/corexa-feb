<?php

namespace App\Livewire\Concerns;

/** Alur impor dua langkah: periksa file, lalu impor; laporan lengkap dapat diunduh. */
trait ReviewsImports
{
    public ?array $importResult = null;
    /** Hasil pemeriksaan belum disimpan; hanya berlaku untuk file yang sedang dipilih. */
    public bool $isPreview = false;

    public function updatedUploadedFile(): void
    {
        $this->reset('importResult', 'isPreview');
    }

    public function downloadImportReport()
    {
        abort_if($this->importResult === null, 404);

        $rows = [
            ...array_map(fn ($text) => ['Gagal', $text], $this->importResult['errors'] ?? []),
            ...array_map(fn ($text) => ['Duplikat', $text], $this->importResult['duplicates'] ?? []),
        ];

        return response()->streamDownload(function () use ($rows) {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF"); // Agar Excel membaca UTF-8.
            fputcsv($stream, ['Jenis', 'Keterangan']);
            foreach ($rows as [$type, $text]) {
                // Teks berasal dari file unggahan; cegah Excel membacanya sebagai rumus.
                $text = (string) $text;
                fputcsv($stream, [$type, preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text]);
            }
            fclose($stream);
        }, 'laporan-impor.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
