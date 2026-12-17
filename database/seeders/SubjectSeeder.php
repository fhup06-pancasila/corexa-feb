<?php

namespace Database\Seeders;

use App\Models\Subject;
use Illuminate\Database\Seeder;

class SubjectSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Subject::firstOrCreate(['code' => 'EKM201', 'name' => 'Manajemen Operasi']);
        Subject::firstOrCreate(['code' => 'EKU101', 'name' => 'Ekonomi Makro']);
        Subject::firstOrCreate(['code' => 'DASPRO', 'name' => 'Dasar Pemrograman']);
        Subject::firstOrCreate(['code' => 'STRUKDAT', 'name' => 'Struktur Data']);
        Subject::firstOrCreate(['code' => 'AKuntansi', 'name' => 'Dasar Akuntansi']);
    }
}
