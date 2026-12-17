<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class UsersTemplateSheet implements FromArray, WithHeadings, WithTitle, WithStyles, WithColumnFormatting
{
    public function headings(): array
    {
        return [
            'nama_mahasiswa',
            'npm',
            'prodi_nama',
            'email',
            'password',
        ];
    }

    /**
     * Satu baris contoh yang dapat ditimpa.
     */
    public function array(): array
    {
        return [
            ['Ani Suryani', '202301001', 'Manajemen', 'ani.s@example.com', 'password123'],
        ];
    }

    public function title(): string
    {
        return 'Template Mahasiswa';
    }

    public function columnFormats(): array
    {
        // NPM sebagai teks agar angka nol di depan tidak hilang.
        return ['B' => NumberFormat::FORMAT_TEXT];
    }

    public function styles(Worksheet $sheet)
    {
        $sheet->getStyle('A1:E1')->getFont()->setBold(true);
        foreach (range('A', 'E') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }
        $sheet->getStyle('B2:B1000')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
    }
}
