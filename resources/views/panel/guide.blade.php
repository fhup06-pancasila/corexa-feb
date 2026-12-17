<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">Panduan Pengelola Ujian</h2>
    </x-slot>

    {{-- Perbarui tanggal dan isi setiap kali alur di aplikasi berubah. --}}
    <div class="py-12">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 text-gray-800 dark:text-gray-200">
            <p class="text-sm text-gray-600 dark:text-gray-400">Versi 14 Desember 2026. Menu Manajemen Master hanya tampil untuk Admin.</p>

            <nav class="mt-4 flex flex-wrap gap-x-5 gap-y-2 text-sm" aria-label="Isi panduan">
                <a href="#persiapan" class="text-indigo-600 hover:underline dark:text-indigo-400">Persiapan sebelum hari ujian</a>
                <a href="#peserta" class="text-indigo-600 hover:underline dark:text-indigo-400">Mendaftarkan peserta</a>
                <a href="#soal" class="text-indigo-600 hover:underline dark:text-indigo-400">Mengisi bank soal</a>
                <a href="#ujian" class="text-indigo-600 hover:underline dark:text-indigo-400">Membuat dan menjadwalkan ujian</a>
                <a href="#pantau" class="text-indigo-600 hover:underline dark:text-indigo-400">Memantau ujian berlangsung</a>
                <a href="#hasil" class="text-indigo-600 hover:underline dark:text-indigo-400">Memeriksa hasil</a>
                <a href="#kendala" class="text-indigo-600 hover:underline dark:text-indigo-400">Penanganan kendala</a>
            </nav>

            <section id="persiapan" class="mt-10 scroll-mt-6">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Persiapan sebelum hari ujian</h3>
                <ol class="mt-3 list-decimal space-y-2 pl-5 leading-relaxed">
                    <li>Unduh backup melalui Manajemen Master &gt; Backup Database, lalu simpan di lokasi yang aksesnya dibatasi.</li>
                    <li>Pastikan prodi dan topik/mata kuliah sudah ada. Nama prodi pada file impor harus sama dengan nama di Manajemen Prodi.</li>
                    <li>Minta tim teknis menjalankan <code class="rounded bg-gray-100 px-1 text-sm dark:bg-gray-700">php artisan exam:audit-integrity</code> dan menindaklanjuti temuannya. Perintah ini hanya membaca data.</li>
                    <li>Minta satu akun uji masuk dari perangkat yang akan dipakai peserta, lalu mencoba mode layar penuh dan penyimpanan jawaban.</li>
                </ol>
            </section>

            <section id="peserta" class="mt-10 scroll-mt-6">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Mendaftarkan peserta</h3>
                <ol class="mt-3 list-decimal space-y-2 pl-5 leading-relaxed">
                    <li>Buka Manajemen Master &gt; Manajemen Pengguna, pilih impor mahasiswa, lalu unduh template.</li>
                    <li>Isi sheet pertama tanpa mengubah judul kolom. Tulis NPM sebagai teks agar angka nol di depan tidak hilang. Password minimal 8 karakter.</li>
                    <li>Pilih file, lalu tekan Periksa File. Langkah ini belum menyimpan apa pun.</li>
                    <li>Bila ada baris tidak valid, unduh laporan lengkap (CSV), perbaiki file, lalu periksa ulang.</li>
                    <li>Tekan Simpan Data yang Valid. Baris yang tidak valid tidak disimpan; NPM yang sudah terdaftar selalu ditolak.</li>
                </ol>
            </section>

            <section id="soal" class="mt-10 scroll-mt-6">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Mengisi bank soal</h3>
                <ol class="mt-3 list-decimal space-y-2 pl-5 leading-relaxed">
                    <li>Buka Bank Soal &gt; Impor Soal dan unduh template. Opsi A sampai D wajib diisi, opsi E boleh kosong.</li>
                    <li>Kunci harus menunjuk opsi yang terisi. Media gambar dan bobot per soal belum didukung; semua soal bernilai sama.</li>
                    <li>Tekan Periksa File. Soal dengan teks dan opsi yang sama pada prodi dan topik yang sama ditandai duplikat.</li>
                    <li>Duplikat dilewati secara bawaan. Centang pilihan menyimpan soal yang sudah ada hanya bila memang disengaja.</li>
                    <li>Soal yang sudah dipakai ujian tidak dapat diubah atau dihapus. Arsipkan soal itu dan buat soal baru bila perlu perbaikan.</li>
                </ol>
            </section>

            <section id="ujian" class="mt-10 scroll-mt-6">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Membuat dan menjadwalkan ujian</h3>
                <ol class="mt-3 list-decimal space-y-2 pl-5 leading-relaxed">
                    <li>Buka Manajemen Ujian, isi judul, prodi, nilai kelulusan, jadwal, serta jumlah soal per topik. Durasi selalu 100 menit.</li>
                    <li>Waktu akhir jadwal hanya membatasi kapan peserta boleh mulai. Peserta yang mulai tepat sebelum batas tetap mendapat 100 menit.</li>
                    <li>Sistem menolak aturan yang meminta soal lebih banyak daripada soal aktif di bank soal.</li>
                    <li>Jangan menghapus ujian yang sudah dikerjakan: attempt dan jawabannya ikut terhapus.</li>
                </ol>
            </section>

            <section id="pantau" class="mt-10 scroll-mt-6">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Memantau ujian berlangsung</h3>
                <ol class="mt-3 list-decimal space-y-2 pl-5 leading-relaxed">
                    <li>Buka monitor dari daftar ujian untuk melihat peserta yang belum mulai, sedang mengerjakan, dan selesai.</li>
                    <li>Buka detail attempt untuk melihat jawaban, waktu simpan terakhir, pelanggaran, dan riwayat aktivitas.</li>
                    <li>Pindah tab lebih dari 1,5 detik atau keluar dari layar penuh tercatat sebagai pelanggaran. Ujian tetap berjalan; sistem tidak memberi sanksi sendiri.</li>
                    <li>Peserta bertanda Perlu ditinjau di monitor menunggu keputusan Anda. Buka Lihat detail, isi alasan, lalu pilih Tidak ada sanksi atau nilai 0.</li>
                    <li>Nilai 0 dapat diberikan saat ujian berjalan atau sesudah selesai. Sertifikat yang sudah terbit ikut dicabut, dan keputusan ini tidak dapat dibatalkan dari aplikasi.</li>
                    <li>Sampaikan aturan itu kepada peserta sebelum mulai, termasuk agar mematikan notifikasi perangkat.</li>
                </ol>
            </section>

            <section id="hasil" class="mt-10 scroll-mt-6">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Memeriksa hasil</h3>
                <ol class="mt-3 list-decimal space-y-2 pl-5 leading-relaxed">
                    <li>Buka Manajemen Master &gt; Hasil Ujian Mahasiswa, lalu pilih peserta untuk melihat rincian jawaban, kunci, dan perhitungan.</li>
                    <li>Nilai = jumlah benar dibagi jumlah soal dikali 100, dibulatkan. Jawaban kosong dihitung salah.</li>
                    <li>Peringatan data lama berarti kunci saat ujian tidak tersimpan. Jangan memakai rincian itu sebagai bukti kunci historis.</li>
                    <li>Jangan mengubah nilai atau kunci langsung di database. Koreksi memerlukan keputusan penanggung jawab akademik dan catatan nilai sebelum serta sesudah.</li>
                </ol>
            </section>

            <section id="kendala" class="mt-10 scroll-mt-6">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Penanganan kendala</h3>
                <dl class="mt-3 divide-y divide-gray-200 dark:divide-gray-700">
                    <div class="py-4">
                        <dt class="font-semibold">Koneksi peserta terputus</dt>
                        <dd class="mt-1 leading-relaxed">Minta peserta tetap di halaman ujian. Jawaban disimpan sementara di perangkat dan dikirim otomatis saat koneksi pulih. Waktu tetap berjalan di server.</dd>
                        <dd class="mt-1 leading-relaxed text-gray-600 dark:text-gray-400">Pastikan status kembali menjadi tersimpan. Jawaban yang tiba setelah waktu habis tidak dinilai.</dd>
                    </div>
                    <div class="py-4">
                        <dt class="font-semibold">Sesi login berakhir</dt>
                        <dd class="mt-1 leading-relaxed">Minta peserta menekan Login Kembali &amp; Lanjutkan Ujian pada perangkat dan browser yang sama.</dd>
                        <dd class="mt-1 leading-relaxed text-gray-600 dark:text-gray-400">Attempt, urutan soal, dan sisa waktu tetap sama. Jangan menghapus data browser sebelum jawaban terkirim.</dd>
                    </div>
                    <div class="py-4">
                        <dt class="font-semibold">Browser tertutup atau perangkat mati</dt>
                        <dd class="mt-1 leading-relaxed">Masuk kembali dan pilih Lanjutkan ujian di daftar ujian.</dd>
                        <dd class="mt-1 leading-relaxed text-gray-600 dark:text-gray-400">Bila harus ganti perangkat, jawaban yang belum terkirim tertinggal di perangkat lama. Jawaban terbaru yang menang bila kedua perangkat mengirim.</dd>
                    </div>
                    <div class="py-4">
                        <dt class="font-semibold">Peserta mengatakan ujian tertutup sendiri</dt>
                        <dd class="mt-1 leading-relaxed">Buka detail attempt, lalu baca alasan selesai dan riwayat aktivitas.</dd>
                        <dd class="mt-1 leading-relaxed text-gray-600 dark:text-gray-400">Catat ID attempt, ID permintaan pada riwayat penutupan, waktu WIB, browser, dan perangkat. Teruskan ke tim teknis.</dd>
                    </div>
                    <div class="py-4">
                        <dt class="font-semibold">Pelanggaran tercatat atau diperselisihkan</dt>
                        <dd class="mt-1 leading-relaxed">Cocokkan penyebab dan waktu pada Tinjauan pelanggaran dengan keterangan peserta, lalu catat keputusan beserta alasannya.</dd>
                        <dd class="mt-1 leading-relaxed text-gray-600 dark:text-gray-400">Bila ragu, jangan beri nilai 0 saat ujian berjalan; keputusan dapat dibuat setelah ujian selesai. Keberatan atas nilai 0 diserahkan kepada penanggung jawab ujian.</dd>
                    </div>
                    <div class="py-4">
                        <dt class="font-semibold">Nilai dipertanyakan</dt>
                        <dd class="mt-1 leading-relaxed">Cocokkan pilihan peserta, kunci, dan rumus pada Hasil Ujian Mahasiswa.</dd>
                        <dd class="mt-1 leading-relaxed text-gray-600 dark:text-gray-400">Tim teknis dapat menjalankan php artisan exam:audit-scores untuk pemeriksaan yang hanya membaca.</dd>
                    </div>
                    <div class="py-4">
                        <dt class="font-semibold">Banyak peserta gagal menyimpan bersamaan</dt>
                        <dd class="mt-1 leading-relaxed">Hubungi tim teknis segera dan catat jam mulai gangguan. Jangan meminta semua peserta memuat ulang bersamaan.</dd>
                        <dd class="mt-1 leading-relaxed text-gray-600 dark:text-gray-400">Tim teknis memeriksa log server dan database. Perpanjangan waktu belum tersedia di aplikasi.</dd>
                    </div>
                </dl>
            </section>
        </div>
    </div>
</x-app-layout>
