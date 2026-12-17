<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Urutan pemanggilan seeder ini sangat penting
        // untuk menjaga integritas relasi (foreign key).
        $this->call([
            ProdiSeeder::class,
            SubjectSeeder::class,
            RoleAndPermissionSeeder::class,
            CertificateTemplateSeeder::class,
            UserSeeder::class, // UserSeeder memanggil Prodi dan Role
            QuestionSeeder::class, // QuestionSeeder memanggil User, Prodi, dan Subject
        ]);
    }
}
