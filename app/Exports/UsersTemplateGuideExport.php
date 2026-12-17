<?php

namespace App\Exports;

use App\Models\Prodi;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class UsersTemplateGuideExport implements FromArray, WithTitle, WithStyles
{
    private int $guideRows = 6;

    public function array(): array
    {
        $rows = [
            ['Kolom', 'Deskripsi', 'Contoh Isian', 'Aturan'],
            ['nama_mahasiswa', 'Nama lengkap mahasiswa.', 'Ani Suryani', 'WAJIB. Maksimal 255 karakter.'],
            ['npm', 'Nomor Pokok Mahasiswa, dipakai sebagai username login.', '202301001', 'WAJIB. Harus unik (belum terdaftar). Isi sebagai teks agar angka nol di depan tidak hilang.'],
            ['prodi_nama', 'Nama Program Studi mahasiswa.', 'Manajemen', 'WAJIB. Harus sama dengan nama Prodi di sistem (lihat daftar di bawah). Huruf besar/kecil tidak dibedakan.'],
            ['email', 'Alamat email mahasiswa.', 'ani.s@example.com', 'Opsional. Jika diisi harus berformat email yang valid.'],
            ['password', 'Password awal untuk login.', 'password123', 'WAJIB. Minimal 8 karakter.'],
            [],
            ['Catatan', 'Isi data pada sheet "Template Mahasiswa". Jangan mengubah baris header. Sheet petunjuk ini tidak ikut diimpor dan baris kosong dilewati.'],
            [],
            ['Daftar Prodi yang terdaftar di sistem'],
        ];

        foreach (Prodi::orderBy('name')->pluck('name') as $name) {
            $rows[] = [$name];
        }

        return $rows;
    }

    public function title(): string
    {
        return 'Petunjuk Pengisian';
    }

    public function styles(Worksheet $sheet)
    {
        $sheet->getStyle('A1:D1')->getFont()->setBold(true);
        $sheet->getStyle('A8')->getFont()->setBold(true);
        $sheet->getStyle('A10')->getFont()->setBold(true);
        $sheet->getColumnDimension('A')->setWidth(28);
        $sheet->getColumnDimension('B')->setWidth(50);
        $sheet->getColumnDimension('C')->setWidth(22);
        $sheet->getColumnDimension('D')->setWidth(60);
        $sheet->getStyle('A1:D8')->getAlignment()->setWrapText(true)->setVertical('top');
    }
}
