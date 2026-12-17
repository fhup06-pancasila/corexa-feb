<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class QuestionsTemplateSheet implements FromArray, WithHeadings, WithTitle, WithStyles
{
    /**
     * Mendefinisikan header kolom.
     */
    public function headings(): array
    {
        return [
            'prodi_nama',
            'subject_nama',
            'ragam_soal',
            'butir_soal',
            'opsi_a',
            'opsi_b',
            'opsi_c',
            'opsi_d',
            'opsi_e',
            'kunci_jawaban',
            'penjelasan_jawaban',
            'cpl',
            'level_kognitif',
            'tingkat_kesukaran',
            'indikator',
        ];
    }

    /**
     * Menambahkan satu baris data contoh.
     */
    public function array(): array
    {
        return [
            [
                'Manajemen',
                'Manajemen Operasi',
                'A',
                'Manakah pernyataan berikut yang paling tepat menggambarkan definisi manajemen operasi?',
                'Proses pengawasan terhadap kinerja keuangan perusahaan.',
                'Serangkaian kegiatan yang mengubah input menjadi output.',
                'Aktivitas pemasaran produk untuk meningkatkan penjualan.',
                'Proses pengambilan keputusan dalam manajemen strategis.',
                '',
                'B',
                'Manajemen operasi adalah serangkaian kegiatan yang membuat barang/jasa melalui perubahan input menjadi output.',
                '1.1 Menjelaskan pengertian MO',
                'C2',
                'Md',
                'Mahasiswa dapat menjelaskan definisi Manajemen Operasi.',
            ],
        ];
    }

    /**
     * Memberi nama pada sheet ini.
     */
    public function title(): string
    {
        return 'Template Soal';
    }

    /**
     * Memberi style pada sheet (header bold dan auto-size).
     */
    public function styles(Worksheet $sheet)
    {
        $sheet->getStyle('A1:O1')->getFont()->setBold(true);
        foreach (range('A', 'O') as $columnID) {
            $sheet->getColumnDimension($columnID)->setAutoSize(true);
        }
    }
}
