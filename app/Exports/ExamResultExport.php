<?php

namespace App\Exports;

use App\Models\ExamAttempt;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

class ExamResultExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize
{
    protected int $examId;

    public function __construct(int $examId)
    {
        $this->examId = $examId;
    }

    /**
     * @return \Illuminate\Database\Query\Builder
     */
    public function query()
    {
        return ExamAttempt::query()
            ->where('exam_id', $this->examId)
            ->where('status', '!=', 'in_progress')
            ->with(['student', 'exam']);
    }

    /**
     * @return array
     */
    public function headings(): array
    {
        return [
            'NPM',
            'Nama Mahasiswa',
            'Program Studi',
            'Waktu Selesai',
            'Skor',
            'Status',
        ];
    }

    /**
     * @param ExamAttempt $attempt
     * @return array
     */
    public function map($attempt): array
    {
        return [
            $attempt->student->identifier,
            $attempt->student->name,
            $attempt->exam->prodi->name,
            $attempt->submitted_at->format('d-m-Y H:i:s'),
            $attempt->score,
            ucfirst($attempt->status === 'passed' ? 'Lulus' : 'Tidak Lulus'),
        ];
    }
}
