<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Template impor mahasiswa, disusun seperti template impor soal:
 * sheet pertama berisi data yang diimpor, sheet kedua berisi petunjuk pengisian.
 */
class UsersTemplateExport implements WithMultipleSheets
{
    use Exportable;

    public function headings(): array
    {
        return (new UsersTemplateSheet())->headings();
    }

    public function sheets(): array
    {
        return [
            new UsersTemplateSheet(),
            new UsersTemplateGuideExport(),
        ];
    }
}
