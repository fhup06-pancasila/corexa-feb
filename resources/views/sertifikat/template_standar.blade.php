<!DOCTYPE html>
<html lang="id">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Sertifikat Kelulusan</title>
    <style>
        /* CSS Reset dan Pengaturan Halaman */
        @page {
            margin: 0;
            size: A4 landscape;
        }
        * {
            box-sizing: border-box;
        }
        html, body {
            margin: 0;
            padding: 0;
            width: 100%;
            height: 100%;
            font-family: 'Georgia', 'Times New Roman', serif;
            color: #333;
            text-align: center;
        }

        /* Kontainer Utama dengan Bingkai */
        .container {
            width: 100%;
            height: 100%;
            padding: 20px;
            background-color: #F8F9FA;
            border: 10px solid #0D244F; /* Biru Navy Gelap */
        }

        /* Kotak Konten Dalam dengan Bingkai Dekoratif */
        .content {
            width: 100%;
            height: 100%;
            padding: 40px;
            border: 3px solid #C0A57B; /* Emas */
            position: relative;
        }

        /* Tipografi */
        .main-title {
            font-size: 42px;
            color: #0D244F;
            margin: 20px 0 0 0;
            font-weight: bold;
            letter-spacing: 2px;
        }
        .subtitle {
            font-size: 18px;
            color: #555;
            margin: 5px 0 35px 0;
            letter-spacing: 1px;
            font-family: "Helvetica", Arial, sans-serif;
        }
        .text-normal {
            font-size: 16px;
            color: #444;
            margin-top: 30px;
            font-family: "Helvetica", Arial, sans-serif;
        }
        .recipient-name {
            font-family: 'Brush Script MT', cursive;
            font-size: 52px;
            font-weight: normal;
            color: #0D244F;
            margin: 15px 0;
            border-bottom: 2px solid #C0A57B;
            display: inline-block;
            padding: 0 40px 5px 40px;
        }
        .reason {
            font-size: 15px;
            color: #333;
            margin-top: 25px;
            line-height: 1.6;
            font-family: "Helvetica", Arial, sans-serif;
        }
        .exam-title {
            font-weight: bold;
        }

        /* Area Tanda Tangan */
        .footer {
            position: absolute;
            bottom: 80px;
            left: 50px;
            right: 50px;
        }
        .signature-table {
            width: 100%;
            border-collapse: collapse;
        }
        .signature-cell {
            width: 50%;
            padding: 0 30px;
        }
        .signature-line {
            width: 250px;
            border-bottom: 1px solid #333;
            margin: 60px auto 5px auto;
        }
        .signature-name {
            font-weight: bold;
            margin: 0;
            font-family: "Helvetica", Arial, sans-serif;
        }
        .signature-title {
            font-size: 14px;
            color: #666;
            margin: 0;
            font-family: "Helvetica", Arial, sans-serif;
        }

        /* Kode Sertifikat */
        .certificate-code {
            position: absolute;
            bottom: 20px;
            left: 50px;
            font-size: 11px;
            color: #888;
            font-family: "Helvetica", Arial, sans-serif;
        }

        /* Placeholder Stempel Universitas */
        .seal {
            position: absolute;
            bottom: 70px;
            left: 50%;
            margin-left: -50px;
            width: 100px;
            height: 100px;
            opacity: 0.1;
        }
    </style>
</head>
<body>
<div class="container">
    <div class="content">

        {{-- Anda bisa menambahkan logo universitas di sini jika ada --}}
        {{-- <img src="..." style="width: 80px; margin-bottom: 10px;"> --}}

        <h1 class="main-title">SERTIFIKAT KELULUSAN</h1>
        <p class="subtitle">CERTIFICATE OF COMPLETION</p>

        <p class="text-normal">Dengan ini menyatakan bahwa:</p>
        <h2 class="recipient-name">{{ $student_name }}</h2>

        <p class="reason">
            Telah berhasil menyelesaikan dan dinyatakan <strong>LULUS</strong>
            dengan skor <strong>{{ $score }}</strong> dalam ujian:
            <br>
            <strong class="exam-title">{{ $exam_title }}</strong>
        </p>

        <!-- Placeholder untuk Stempel Universitas -->
        <img class="seal" src="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMDAgMjAwIj48Y2lyY2xlIGN4PSIxMDAiIGN5PSIxMDAiIHI9IjkwIiBmaWxsPSJub25lIiBzdHJva2U9IiM1NTUiIHN0cm9rZS13aWR0aD0iMyIvPjxjaXJjbGUgY3g9IjEwMCIgY3k9IjEwMCIgcj0iODAiIGZpbGw9Im5vbmUiIHN0cm9rZT0iIzU1NSIgc3Ryb2tlLXdpZHRoPSIxIi8+PHRleHQgeD0iMTAwIiB5PSI3MCIgZm9udC1mYW1pbHk9InNlcmlmIiBmb250LXNpemU9IjI0IiB0ZXh0LWFuY2hvcj0ibWlkZGxlIj5VTklWRVJTSVRBUzwvdGV4dD48dGV4dCB4PSIxMDAiIHk9IjEzMCIgZm9udC1mYW1pbHk9InNlcmlmIiBmb250LXNpemU9IjI0IiB0ZXh0LWFuY2hvcj0ibWlkZGxlIj5QQU5DQVNJTEE8L3RleHQ+PC9zdmc+" alt="Seal">

        <div class="footer">
            <table class="signature-table">
                <tr>
                    <td class="signature-cell">
                        <div class="signature-line"></div>
                        <p class="signature-name">Nama Rektor</p>
                        <p class="signature-title">Rektor Universitas</p>
                    </td>
                    <td class="signature-cell">
                        <div class="signature-line"></div>
                        <p class="signature-name">Nama Dekan</p>
                        <p class="signature-title">Dekan Fakultas</p>
                    </td>
                </tr>
            </table>
        </div>

        <div class="certificate-code">
            Kode Verifikasi: {{ $certificate_code }} | Diterbitkan: {{ $issued_date }}
        </div>
    </div>
</div>
</body>
</html>

