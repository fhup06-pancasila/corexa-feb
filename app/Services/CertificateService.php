<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\ExamAttempt;
// Ganti fasad dari SnappyImage kembali ke SnappyPdf
use Barryvdh\Snappy\Facades\SnappyPdf as PDF;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
// Tambahkan ini untuk mengembalikan response download
use Symfony\Component\HttpFoundation\StreamedResponse;
use InvalidArgumentException;

class CertificateService
{
    /**
     * HANYA membuat catatan sertifikat di database tanpa membuat file fisik.
     */
    public function createRecordForAttempt(ExamAttempt $successfulAttempt): Certificate
    {
        if ($successfulAttempt->status !== 'passed') {
            throw new InvalidArgumentException('Sertifikat hanya bisa dibuat untuk ujian yang lulus.');
        }

        if ($successfulAttempt->certificate()->exists()) {
            return $successfulAttempt->certificate;
        }

        if (!$successfulAttempt->exam->certificateTemplate) {
            throw new \Exception('Template sertifikat untuk ujian ini tidak ditemukan.');
        }

        return Certificate::create([
            'user_id' => $successfulAttempt->user_id,
            'exam_attempt_id' => $successfulAttempt->id,
            'certificate_code' => 'CERT-' . now()->year . '-' . Str::upper(Str::random(8)),
            'path' => null, // Path tetap null karena file dibuat on-the-fly
            'issued_at' => now(),
        ]);
    }

    /**
     * Membuat file PDF sertifikat on-the-fly dan mengirimkannya sebagai download.
     */
    public function generateAndStream(Certificate $certificate): StreamedResponse
    {
        $attempt = $certificate->examAttempt;
        $student = $attempt->student;
        $exam = $attempt->exam;
        $template = $exam->certificateTemplate;

        $dataForView = [
            'student_name' => $student->name,
            'student_npm' => $student->identifier,
            'exam_title' => $exam->title,
            'score' => $attempt->score,
            'issued_date' => $certificate->issued_at->format('d F Y'),
            'certificate_code' => $certificate->certificate_code,
        ];

        // Buat PDF dari template view menggunakan Snappy
        $pdf = PDF::loadView('sertifikat.template_standar', $dataForView)
            ->setPaper('a4', 'landscape') // Atur orientasi dan ukuran kertas
            ->setOption('margin-top', 0)
            ->setOption('margin-right', 0)
            ->setOption('margin-bottom', 0)
            ->setOption('margin-left', 0);

        // Siapkan nama file untuk diunduh
        $fileName = 'sertifikat-' . Str::slug($exam->title) . '-' . Str::slug($student->name) . '.pdf';

        // Kembalikan sebagai response download langsung ke browser
        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->output();
        }, $fileName);
    }
}

