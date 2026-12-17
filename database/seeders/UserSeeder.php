<?php

namespace Database\Seeders;

use App\Models\Prodi;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Membuat Admin
        $admin = User::firstOrCreate(
            ['identifier' => 'admin'],
            [
                'name' => 'Administrator',
                'email' => 'admin@admin.com',
                'password' => Hash::make('admin'),
            ]
        );
        $admin->assignRole('Admin');

        // Mengambil Prodi untuk Dosen dan Mahasiswa
        $prodiManajemen = Prodi::where('name', 'Manajemen')->first();
        $prodiInformatika = Prodi::where('name', 'Teknik Informatika')->first();

        // Membuat Dosen
        $dosenManajemen = User::firstOrCreate(
            ['identifier' => 'dosen_manajemen'],
            [
                'name' => 'Dr. Satria Yunas',
                'email' => 'satria@ujian.com',
                'password' => Hash::make('password'),
                'prodi_id' => $prodiManajemen->id,
            ]
        );
        $dosenManajemen->assignRole('Dosen');

        $dosenInformatika = User::firstOrCreate(
            ['identifier' => 'dosen_informatika'],
            [
                'name' => 'Dr. Budi Raharjo',
                'email' => 'budi@ujian.com',
                'password' => Hash::make('password'),
                'prodi_id' => $prodiInformatika->id,
            ]
        );
        $dosenInformatika->assignRole('Dosen');


        // Membuat Mahasiswa
        $mahasiswaManajemen = User::firstOrCreate(
            ['identifier' => '1122210193'], // NPM
            [
                'name' => 'Asmaa Nur Izzati',
                'email' => 'asmaa@ujian.com',
                'password' => Hash::make('password'),
                'prodi_id' => $prodiManajemen->id,
            ]
        );
        $mahasiswaManajemen->assignRole('Mahasiswa');

        $mahasiswaInformatika = User::firstOrCreate(
            ['identifier' => '1122112345'], // NPM
            [
                'name' => 'Rina Hartati',
                'email' => 'rina@ujian.com',
                'password' => Hash::make('password'),
                'prodi_id' => $prodiInformatika->id,
            ]
        );
        $mahasiswaInformatika->assignRole('Mahasiswa');
    }
}
