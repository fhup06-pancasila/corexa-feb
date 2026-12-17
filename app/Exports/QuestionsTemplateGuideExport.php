<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class QuestionsTemplateGuideExport implements FromArray, WithTitle, WithStyles
{
    /**
     * Data penjelasan untuk setiap kolom.
     */
    public function array(): array
    {
        return [
            ['Kolom', 'Deskripsi', 'Contoh Isian', 'Aturan'],
            ['prodi_nama', 'Nama Program Studi', 'Manajemen', 'WAJIB. Harus sama persis dengan nama Prodi yang ada di sistem.'],
            ['subject_nama', 'Nama Mata Kuliah atau Topik Soal', 'Manajemen Operasi', 'WAJIB. Harus sama persis dengan nama Mata Kuliah di sistem.'],
            ['ragam_soal', 'Kode untuk format/tipe soal.', 'A', 'WAJIB. Isi dengan: A (PG Biasa), B (Sebab-Akibat), C (Melengkapi Berganda).'],
            ['butir_soal', 'Teks pertanyaan utama.', 'Manakah pernyataan berikut...', 'WAJIB. Untuk tipe B & C, gunakan ALT+Enter untuk baris baru di dalam sel.'],
            ['opsi_a', 'Teks untuk pilihan jawaban A.', 'Jawaban pilihan A', 'WAJIB untuk ragam soal A, B, C.'],
            ['opsi_b', 'Teks untuk pilihan jawaban B.', 'Jawaban pilihan B', 'WAJIB untuk ragam soal A, B, C.'],
            ['opsi_c', 'Teks untuk pilihan jawaban C.', 'Jawaban pilihan C', 'WAJIB untuk ragam soal A, B, C.'],
            ['opsi_d', 'Teks untuk pilihan jawaban D.', 'Jawaban pilihan D', 'WAJIB untuk ragam soal A, B, C.'],
            ['opsi_e', 'Teks untuk pilihan jawaban E (jika ada).', 'Jawaban pilihan E', 'Opsional.'],
            ['kunci_jawaban', 'Huruf dari pilihan jawaban yang benar.', 'B', 'WAJIB. Isi dengan satu huruf (A, B, C, D, atau E). Case-insensitive.'],
            ['penjelasan_jawaban', 'Penjelasan atau rasionalisasi dari jawaban yang benar.', 'Jawaban B benar karena...', 'WAJIB.'],
            ['cpl', 'Kode CPL/TIK yang terkait dengan soal.', '1.1 Menjelaskan konsep dasar', 'Opsional. Maksimal 255 karakter.'],
            ['level_kognitif', 'Level kognitif Taksonomi Bloom.', 'C2', 'Opsional. Isi dengan C1, C2, C3, C4, C5, atau C6.'],
            ['tingkat_kesukaran', 'Tingkat kesulitan soal.', 'Md', 'Opsional. Isi dengan Md (Mudah), Sd (Sedang), atau Sk (Sukar).'],
            ['indikator', 'Indikator pencapaian kompetensi soal.', 'Mahasiswa dapat membedakan...', 'Opsional.'],
        ];
    }

    /**
     * Memberi nama pada sheet ini.
     */
    public function title(): string
    {
        return 'Petunjuk Pengisian';
    }

    /**
     * Memberi style pada sheet.
     */
    public function styles(Worksheet $sheet)
    {
        $sheet->getStyle('A1:D1')->getFont()->setBold(true);
        $sheet->getColumnDimension('A')->setAutoSize(true);
        $sheet->getColumnDimension('B')->setWidth(50);
        $sheet->getColumnDimension('C')->setAutoSize(true);
        $sheet->getColumnDimension('D')->setWidth(60);

        // Word wrap for long text
        $sheet->getStyle('A1:D16')->getAlignment()->setWrapText(true);
        $sheet->getStyle('A1:D16')->getAlignment()->setVertical('top');
    }
}
