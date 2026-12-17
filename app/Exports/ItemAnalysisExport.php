<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

class ItemAnalysisExport implements FromCollection, WithHeadings, WithMapping, ShouldAutoSize
{
    protected Collection $itemAnalysis;

    public function __construct(Collection $itemAnalysis)
    {
        $this->itemAnalysis = $itemAnalysis;
    }

    /**
     * @return Collection
     */
    public function collection()
    {
        return $this->itemAnalysis;
    }

    /**
     * @return array
     */
    public function headings(): array
    {
        return [
            'Butir Soal',
            'Jumlah Menjawab Benar',
            'Jumlah Menjawab Salah',
            'Total Menjawab',
            'Persentase Jawaban Benar (%)',
        ];
    }

    /**
     * @param mixed $item
     * @return array
     */
    public function map($item): array
    {
        return [
            $item['question_text'],
            $item['correct_count'],
            $item['incorrect_count'],
            $item['total_answers'],
            $item['correct_percentage'],
        ];
    }
}
