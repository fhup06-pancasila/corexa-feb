<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Sertifikat Kelulusan - {{ $certificate->student->name }}</title>
    <!-- Memuat library html2pdf.js dari CDN -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js" xintegrity="sha512-GsLlZN/3F2ErC5ifS5QtgpiJtWd43JWSuIgh7mbzZ8zBps+dvLusV+eNQATqgA/HdeKFVgA5v3S/cIrLF7QnIg==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <style>
        /* CSS Anda sudah sangat baik dan tidak perlu diubah */
        html, body { margin: 0; padding: 0; width: 100%; height: 100%; font-family: "Helvetica", Arial, sans-serif; color: #333; text-align: center; }
        .outer-border { width: 1123px; height: 794px; padding: 15px; background-color: #F0F5FF; border: 15px solid #1E3A8A; box-sizing: border-box; display: flex; align-items: center; justify-content: center; }
        .content-box { width: 90%; margin: 0 auto; padding: 20px; border: 2px solid #4F46E5; background-color: #ffffff; border-radius: 10px; }
        h1, h2, p { margin: 0; padding: 0; }
        .main-title { font-size: 34px; font-weight: bold; color: #1E3A8A; letter-spacing: 1px; }
        .subtitle { font-size: 16px; color: #4B5563; margin-top: 5px; margin-bottom: 15px; }
        .recipient-label { font-size: 16px; color: #4B5563; margin-top: 15px; }
        .recipient-name { font-size: 30px; font-weight: bold; color: #4F46E5; margin-top: 5px; border-bottom: 1px solid #D1D5DB; display: inline-block; padding: 0 20px 5px 20px; }
        .reason { font-size: 14px; color: #374151; margin-top: 15px; max-width: 580px; margin-left: auto; margin-right: auto; line-height: 1.4; }
        .exam-title { font-weight: bold; color: #1E3A8A; }
        .footer { margin-top: 25px; width: 100%; display: table; }
        .signature-table { width: 100%; text-align: center; border-collapse: collapse; }
        .signature-cell { padding: 0 15px; }
        .signature-line { width: 180px; border-bottom: 1px solid #333; margin: 30px auto 5px auto; }
        .signature-name { font-weight: bold; font-size: 14px; }
        .signature-title { font-size: 12px; color: #6B7280; }
        .certificate-code { margin-top: 20px; font-size: 10px; color: #6B7280; }
    </style>
</head>
<body>
@isset($certificate)
    <div id="certificate-to-print" class="outer-border">
        <div class="content-box">
            <h1 class="main-title">SERTIFIKAT KELULUSAN</h1>
            <p class="subtitle">CERTIFICATE OF COMPLETION</p>
            <p class="recipient-label">Sertifikat ini diberikan kepada:</p>
            <h2 class="recipient-name">{{ $certificate->student->name }}</h2>
            <p class="reason">
                Karena telah berhasil menyelesaikan dan dinyatakan <strong>LULUS</strong>
                dengan skor <strong>{{ $certificate->examAttempt->score }}</strong> dalam ujian:
                <br>
                <span class="exam-title">{{ $certificate->examAttempt->exam->title }}</span>
            </p>
            <div class="footer">
                <table class="signature-table">
                    <tr><td class="signature-cell"><div class="signature-line"></div><p class="signature-name">Nama Rektor</p><p class="signature-title">Rektor Universitas</p></td><td class="signature-cell"><div class="signature-line"></div><p class="signature-name">Nama Dekan</p><p class="signature-title">Dekan Fakultas</p></td></tr>
                </table>
            </div>
            <div class="certificate-code">
                Kode Verifikasi: {{ $certificate->certificate_code }} | Diterbitkan: {{ $certificate->issued_at->format('d F Y') }}
            </div>
        </div>
    </div>

    <script>
        function generatePdf() {
            // Memberi sedikit waktu agar halaman render sempurna sebelum dicetak
            setTimeout(() => {
                const element = document.getElementById('certificate-to-print');
                const studentName = "{{ \Illuminate\Support\Str::slug($certificate->student->name) }}";
                const examTitle = "{{ \Illuminate\Support\Str::slug($certificate->examAttempt->exam->title) }}";

                const opt = {
                    margin:       0,
                    filename:     `sertifikat-${examTitle}-${studentName}.pdf`,
                    image:        { type: 'jpeg', quality: 0.98 },
                    html2canvas:  { scale: 2, useCORS: true },
                    jsPDF:        { unit: 'mm', format: 'a4', orientation: 'landscape' }
                };

                // Membuat dan mengunduh PDF
                html2pdf().set(opt).from(element).save().then(() => {
                    // Setelah diunduh, jendela bisa ditutup secara otomatis
                    setTimeout(() => window.close(), 500);
                });
            }, 100); // Penundaan 100ms
        }

        // Panggil fungsi generatePdf() secara otomatis saat halaman dimuat
        window.onload = generatePdf;
    </script>
@else
    <p style="padding: 50px; font-size: 18px; color: #DC2626;"><strong>Error:</strong> Data sertifikat tidak dapat dimuat.</p>
@endisset
</body>
</html>
