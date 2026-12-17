<?php

namespace Database\Seeders;

use App\Models\CertificateTemplate;
use Illuminate\Database\Seeder;

class CertificateTemplateSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        CertificateTemplate::firstOrCreate(
            ['name' => 'Template Standar 2025'],
            ['path' => 'sertifikat.template-standar'] // Mengacu ke view: resources/views/sertifikat/template-standar.blade.php
        );
    }
}
