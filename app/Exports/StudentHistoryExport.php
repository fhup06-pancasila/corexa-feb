<?php

namespace App\Exports;

use App\Models\User;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

class StudentHistoryExport implements FromCollection, WithHeadings, WithMapping, ShouldAutoSize
{
    protected User $student;

    public function __construct(User $student)
    {
        $this->student = $student;
    }

    /**
     * @return \Illuminate\Support\Collection
     */
    public function collection()
    {
        return $this->student->examAttempts()
            ->where('status', '!=', 'in_progress')
            ->with('exam')
            ->latest('submitted_at')
            ->get();
    }

    /**
     * @return array
     */
    public function headings(): array
    {
        return [
            'Nama Ujian',
            'Tanggal Pengerjaan',
            'Skor',
            'Status',
        ];
    }

    /**
     * @param mixed $attempt
     * @return array
     */
    public function map($attempt): array
    {
        return [
            $attempt->exam->title,
            $attempt->submitted_at->format('d-m-Y H:i:s'),
            $attempt->score,
            ucfirst($attempt->status === 'passed' ? 'Lulus' : 'Tidak Lulus'),
        ];
    }
}
