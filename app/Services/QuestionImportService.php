<?php

namespace App\Services;

use App\Imports\QuestionsImport;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Facades\Excel;

class QuestionImportService
{
    /**
     * Mengimpor data soal dari file Excel dan mengembalikan hasilnya.
     * Soal yang sama dengan bank soal dilewati kecuali $importDuplicates bernilai true.
     */
    public function importQuestions(UploadedFile $file, ?array $allowedProdiIds, bool $importDuplicates = false): array
    {
        return $this->run($file, new QuestionsImport($allowedProdiIds, importDuplicates: $importDuplicates));
    }

    /** Memeriksa file dengan aturan yang sama seperti impor, tanpa menyimpan soal. */
    public function previewQuestions(UploadedFile $file, ?array $allowedProdiIds): array
    {
        return $this->run($file, new QuestionsImport($allowedProdiIds, dryRun: true));
    }

    private function run(UploadedFile $file, QuestionsImport $import): array
    {
        $failure = null;

        try {
            Excel::import($import, $file);

            if ($import->getSuccessCount() + $import->getFailedCount() + count($import->getDuplicates()) === 0) {
                $failure = 'Sheet soal tidak berisi baris untuk diimpor.';
            }
        } catch (\Exception $e) {
            $failure = 'File tidak dapat diproses: ' . $e->getMessage();
        }

        return [
            'success_count' => $import->getSuccessCount(),
            'failed_count' => $import->getFailedCount() + ($failure === null ? 0 : 1),
            'duplicate_count' => count($import->getDuplicates()),
            'duplicates' => $import->getDuplicates(),
            'errors' => $failure === null ? $import->getErrors() : [...$import->getErrors(), $failure],
        ];
    }
}
