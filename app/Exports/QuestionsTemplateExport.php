<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\Exportable;

class QuestionsTemplateExport implements WithMultipleSheets
{
    use Exportable;

    /**
     * Mengatur sheet mana saja yang akan dibuat di dalam file Excel.
     */
    public function sheets(): array
    {
        // File Excel akan memiliki dua sheet: Template Soal dan Petunjuk Pengisian
        return [
            new QuestionsTemplateSheet(),
            new QuestionsTemplateGuideExport(),
        ];
    }
}

