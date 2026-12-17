<?php

namespace Database\Seeders;

use App\Models\Prodi;
use Illuminate\Database\Seeder;

class ProdiSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Prodi::firstOrCreate(['name' => 'Manajemen', 'faculty' => 'Fakultas Ekonomi dan Bisnis']);
        Prodi::firstOrCreate(['name' => 'Akuntansi', 'faculty' => 'Fakultas Ekonomi dan Bisnis']);
        Prodi::firstOrCreate(['name' => 'Teknik Informatika', 'faculty' => 'Fakultas Teknik']);
        Prodi::firstOrCreate(['name' => 'Teknik Sipil', 'faculty' => 'Fakultas Teknik']);
    }
}
