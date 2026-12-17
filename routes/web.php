<?php

use App\Models\Certificate;
use App\Http\Controllers\Admin\DatabaseBackupController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

/*
|--------------------------------------------------------------------------
| Rute Publik & Autentikasi
|--------------------------------------------------------------------------
*/

// Halaman selamat datang untuk tamu
Route::view('/', 'welcome');

// Rute pratinjau desain sertifikat (opsional, untuk development)
Route::get('/test-sertifikat-preview', function () {
    $certificate = (object)[
        'student' => (object)['name' => 'Nama Mahasiswa Lengkap'],
        'examAttempt' => (object)[ 'score' => 95, 'exam' => (object)['title' => 'Ujian Akhir Semester Gasal 2025 - Ekonomi Makro'] ],
        'certificate_code' => 'CERT-2025-ABCDE123',
        'issued_at' => now()
    ];
    return view('livewire.pages.mahasiswa.certificate-preview', ['certificate' => $certificate]);
});

// Mengimpor semua rute autentikasi (login, dll.)
require __DIR__.'/auth.php';


/*
|--------------------------------------------------------------------------
| Rute Untuk Pengguna yang Sudah Login
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified'])->group(function () {

    Volt::route('dashboard', 'pages.dashboard')->name('dashboard');
    Volt::route('profile', 'pages.profile')->name('profile');

    // --- RUTE CETAK/UNDUH SERTIFIKAT ---
    Route::get('/sertifikat/{certificate}/cetak', function (Certificate $certificate) {
        if (auth()->id() !== $certificate->user_id && !auth()->user()->hasAnyRole(['Admin', 'Dosen'])) {
            abort(403);
        }

        $certificate->load('examAttempt.exam', 'student');

        // Cari file gambar template (png / jpg / jpeg)
        $templatePath = collect(['png', 'jpg', 'jpeg'])
            ->map(fn ($ext) => storage_path("app/certificates/template.{$ext}"))
            ->first(fn ($path) => file_exists($path));

        if (!$templatePath) {
            abort(500, 'File gambar template sertifikat tidak ditemukan di storage/app/certificates/ (template.png atau template.jpg).');
        }

        $pdf = new \FPDF();

        // Template A4 landscape (297 x 210 mm)
        $pdf->AddPage('L', 'A4'); // ✅ Landscape
        $pdf->Image($templatePath, 0, 0, 297, 210); // ✅ Gambar background full A4 landscape

        // Nama mahasiswa (lebih besar & di tengah)
        $pdf->SetFont('Helvetica', 'B', 28);
        $pdf->SetTextColor(0, 32, 96); // biru elegan
        $pdf->SetXY(0, 65); // posisi Y sekitar tengah sertifikat
        $pdf->Cell(297, 15, strtoupper($certificate->student->name), 0, 0, 'C');

        // Tambahan informasi ujian
        $pdf->SetFont('Helvetica', 'B', 22);
        $pdf->SetTextColor(40, 40, 40);
//        $pdf->SetXY(0, 130);
//        $pdf->Cell(297, 10, "Lulus ujian: {$certificate->examAttempt->exam->title}", 0, 0, 'C');
        $pdf->SetXY(0, 120);
        $pdf->Cell(297, 10, "Dengan Skor: {$certificate->examAttempt->score}", 0, 0, 'C');

        // Kode verifikasi di bawah
        $pdf->SetFont('Helvetica', 'I', 12);
        $pdf->SetTextColor(100, 100, 100);
        $pdf->SetXY(0, 135);
        $pdf->Cell(297, 6, "Kode: {$certificate->certificate_code} | Tgl: {$certificate->issued_at->format('d F Y')}", 0, 0, 'C');

        // Nama file
        $filename = 'sertifikat-' .
            Str::slug($certificate->examAttempt->exam->title) . '-' .
            Str::slug($certificate->student->name) . '.pdf';

        return response($pdf->Output('S', $filename))
            ->header('Content-Type', 'application/pdf');
    })->name('certificates.download');


    // --- RUTE KHUSUS MAHASISWA ---
    Route::middleware('role:Mahasiswa')
        ->prefix('mahasiswa')
        ->name('mahasiswa.')
        ->group(function () {
            Volt::route('ujian', 'pages.mahasiswa.exam-list')->name('exams.list');
            Volt::route('ujian/{exam}/kerjakan', 'pages.mahasiswa.take-exam')->name('exams.take');
            Volt::route('ujian/hasil/{attempt}', 'pages.mahasiswa.exam-result')->name('exams.result');
            Volt::route('sertifikat', 'pages.mahasiswa.certificate-list')->name('certificates.list');
        });

    // --- RUTE KHUSUS DOSEN & ADMIN ---
    Route::middleware('role:Dosen|Admin')
        ->prefix('panel')
        ->name('panel.')
        ->group(function () {
            Route::view('panduan', 'panel.guide')->name('guide');
            Volt::route('bank-soal', 'pages.dosen.question-bank')->name('questions.index');
            Volt::route('manajemen-ujian', 'pages.dosen.exam-builder')->name('exams.index');
            Volt::route('monitor-ujian/{exam}', 'pages.dosen.exam-monitor')->name('exams.monitor');
            Volt::route('monitor-ujian/{exam}/attempt/{attempt}', 'pages.dosen.exam-attempt-detail')->name('exams.attempt-detail');

            // --- RUTE LAPORAN ---
            Route::prefix('laporan')->name('reports.')->group(function () {
                Volt::route('dashboard', 'pages.dosen.reports.dashboard')->name('dashboard');
                Volt::route('analisis-ujian', 'pages.dosen.reports.exam-analysis')->name('exam-analysis');
                Volt::route('performa-mahasiswa', 'pages.dosen.reports.student-performance')->name('student-performance');
                Volt::route('statistik-bank-soal', 'pages.dosen.reports.question-stats')->name('question-stats');

                // RUTE BARU: Untuk melihat detail hasil ujian dari panel laporan
                Volt::route('attempt/{attempt}/hasil', 'pages.mahasiswa.exam-result')->name('attempt.result');
            });
        });

    // --- RUTE KHUSUS ADMIN ---
    Route::middleware('role:Admin')
        ->prefix('admin')
        ->name('admin.')
        ->group(function () {
            Volt::route('manajemen-pengguna', 'pages.admin.user-management')->name('users.index');
            Volt::route('manajemen-prodi', 'pages.admin.prodi-management')->name('prodis.index');
            Volt::route('manajemen-matkul', 'pages.admin.subject-management')->name('subjects.index');
            Volt::route('manajemen-template', 'pages.admin.template-management')->name('templates.index');
            Volt::route('hasil-ujian', 'pages.admin.exam-results')->name('exam-results.index');
            Volt::route('hasil-ujian/{attempt}', 'pages.admin.exam-result-detail')->name('exam-results.show');
            Route::view('backup-database', 'admin.database-backup')->name('database-backup.index');
            Route::post('backup-database/unduh', [DatabaseBackupController::class, 'download'])
                ->middleware('throttle:2,1')
                ->name('database-backup.download');
        });
});

