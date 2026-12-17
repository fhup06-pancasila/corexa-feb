<?php

use App\Exports\UsersTemplateExport;
use App\Models\Prodi;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::create(['name' => 'Mahasiswa']);
    Prodi::create(['name' => 'Manajemen']);
});

test('template peserta dapat diimpor tanpa mengubah header dan semua kolom tersimpan', function () {
    $content = Excel::raw(new UsersTemplateExport, ExcelWriter::XLSX);
    $file = UploadedFile::fake()->createWithContent('template-impor-mahasiswa.xlsx', $content);

    $result = app(UserService::class)->importStudents($file);

    expect($result['success_count'])->toBe(1)
        ->and($result['failed_count'])->toBe(0);

    $user = User::where('identifier', '202301001')->firstOrFail();
    expect($user->name)->toBe('Ani Suryani')
        ->and($user->prodi->name)->toBe('Manajemen')
        ->and($user->email)->toBe('ani.s@example.com')
        ->and(Hash::check('password123', $user->password))->toBeTrue()
        ->and($user->hasRole('Mahasiswa'))->toBeTrue();
});

test('baris dengan NPM duplikat dan prodi tidak dikenal gagal tanpa menghentikan baris valid', function () {
    $rows = [
        (new UsersTemplateExport)->headings(),
        ['Budi', '202301001', 'Manajemen', 'budi@example.com', 'password123'],
        ['Budi Lagi', '202301001', 'Manajemen', 'lagi@example.com', 'password123'],
        ['Cici', '202301002', 'Tidak Ada', 'cici@example.com', 'password123'],
        ['Dodi', '202301003', 'Manajemen', 'dodi@example.com', 'password123'],
    ];

    $stream = fopen('php://temp', 'w+');
    foreach ($rows as $row) {
        fputcsv($stream, $row);
    }
    rewind($stream);
    $file = UploadedFile::fake()->createWithContent('peserta.csv', stream_get_contents($stream));
    fclose($stream);

    $result = app(UserService::class)->importStudents($file);

    expect($result['success_count'])->toBe(2)
        ->and($result['failed_count'])->toBe(2)
        ->and($result['errors'][0])->toContain('Baris 3', 'NPM')
        ->and($result['errors'][1])->toContain('Baris 4', 'Prodi');
    expect(User::whereIn('identifier', ['202301001', '202301003'])->count())->toBe(2);
});

test('file yang gagal dibaca tetap menghasilkan rekap yang dapat ditampilkan', function () {
    $file = UploadedFile::fake()->createWithContent('rusak.xlsx', 'bukan file excel');

    $result = app(UserService::class)->importStudents($file);

    expect($result['success'])->toBeFalse()
        ->and($result['success_count'])->toBe(0)
        ->and($result['failed_count'])->toBe(1)
        ->and($result['errors'])->toHaveCount(1);
});

test('template tanpa baris mahasiswa dilaporkan sebagai gagal', function () {
    $file = UploadedFile::fake()->createWithContent(
        'kosong.csv',
        implode(',', (new UsersTemplateExport)->headings())."\n"
    );

    $result = app(UserService::class)->importStudents($file);

    expect($result['success_count'])->toBe(0)
        ->and($result['failed_count'])->toBe(1)
        ->and($result['errors'][0])->toContain('tidak berisi baris');
});

test('template mahasiswa berisi sheet data dan sheet petunjuk dengan daftar prodi; hanya sheet data yang diimpor', function () {
    Prodi::create(['name' => 'Akuntansi']);
    $content = Excel::raw(new UsersTemplateExport, ExcelWriter::XLSX);

    $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
    file_put_contents($path, $content);
    $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
    expect($spreadsheet->getSheetNames())->toBe(['Template Mahasiswa', 'Petunjuk Pengisian']);
    $guide = collect($spreadsheet->getSheet(1)->toArray())->flatten()->filter()->values();
    expect($guide)->toContain('npm', 'Manajemen', 'Akuntansi');
    @unlink($path);

    $result = app(UserService::class)->importStudents(
        UploadedFile::fake()->createWithContent('template-impor-mahasiswa.xlsx', $content)
    );

    expect($result['success_count'])->toBe(1)
        ->and($result['failed_count'])->toBe(0)
        ->and(User::count())->toBe(1);
});

test('baris kosong dilewati dan nama prodi tidak membedakan huruf besar kecil', function () {
    $rows = [
        (new UsersTemplateExport)->headings(),
        ['Eka', '202301010', 'manajemen', '', 'password123'],
        ['', '', '', '', ''],
        ['Fani', '202301011', 'MANAJEMEN', '', 'password123'],
    ];
    $stream = fopen('php://temp', 'w+');
    foreach ($rows as $row) {
        fputcsv($stream, $row);
    }
    rewind($stream);
    $file = UploadedFile::fake()->createWithContent('peserta.csv', stream_get_contents($stream));
    fclose($stream);

    $result = app(UserService::class)->importStudents($file);

    expect($result['success_count'])->toBe(2)
        ->and($result['failed_count'])->toBe(0)
        ->and(User::whereIn('identifier', ['202301010', '202301011'])->count())->toBe(2);
});

test('pemeriksaan file mahasiswa tidak membuat akun dan menangkap NPM ganda di dalam file', function () {
    $headings = ['nama_mahasiswa', 'npm', 'prodi_nama', 'email', 'password'];
    $prodi = \App\Models\Prodi::firstOrCreate(['name' => 'Prodi Pemeriksaan']);
    $csv = implode("\n", [
        implode(',', $headings),
        "Peserta Satu,90001,{$prodi->name},,rahasia123",
        "Peserta Dua,90001,{$prodi->name},,rahasia123",
    ]);
    $before = User::count();
    $result = app(UserService::class)->importStudents(
        UploadedFile::fake()->createWithContent('mahasiswa.csv', $csv),
        dryRun: true
    );

    expect($result['success_count'])->toBe(1)
        ->and($result['failed_count'])->toBe(1)
        ->and($result['errors'][0])->toContain('Baris 3', 'baris 2')
        ->and(User::count())->toBe($before);
});
