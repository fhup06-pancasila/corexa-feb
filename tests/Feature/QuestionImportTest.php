<?php

use App\Exports\QuestionsTemplateExport;
use App\Exports\QuestionsTemplateSheet;
use App\Models\Prodi;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Services\QuestionImportService;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Livewire\Volt\Volt;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function () {
    Prodi::create(['name' => 'Manajemen']);
    Subject::create(['name' => 'Manajemen Operasi', 'code' => 'MO']);
    $this->actingAs(User::factory()->create(['identifier' => 'dosen-import']));
});

test('template soal resmi dengan sheet petunjuk dapat diimpor tanpa mengganti header', function () {
    $content = Excel::raw(new QuestionsTemplateExport, ExcelWriter::XLSX);
    $file = UploadedFile::fake()->createWithContent('template-impor-soal.xlsx', $content);

    $result = app(QuestionImportService::class)->importQuestions($file, null);

    expect($result['success_count'])->toBe(1)
        ->and($result['failed_count'])->toBe(0)
        ->and(Question::count())->toBe(1);

    $question = Question::with('options')->firstOrFail();
    expect($question->question_format)->toBe('A')
        ->and($question->tik)->toBe('1.1 Menjelaskan pengertian MO')
        ->and($question->explanation)->toContain('Manajemen operasi')
        ->and($question->options)->toHaveCount(4)
        ->and($question->options->firstWhere('is_correct', true)->option_text)
        ->toBe('Serangkaian kegiatan yang mengubah input menjadi output.');
});

test('header atau isi tidak valid dilaporkan per baris sambil tetap mengimpor baris valid', function () {
    $headings = (new QuestionsTemplateSheet)->headings();
    $valid = (new QuestionsTemplateSheet)->array()[0];
    $wrongFormat = $valid;
    $wrongFormat[2] = 'X';
    $missingQuestion = $valid;
    $missingQuestion[3] = '';
    $missingQuestion[0] = 'Tidak Dikenal';

    $stream = fopen('php://temp', 'w+');
    foreach ([$headings, $valid, $wrongFormat, $missingQuestion] as $row) {
        fputcsv($stream, $row);
    }
    rewind($stream);
    $file = UploadedFile::fake()->createWithContent('soal.csv', stream_get_contents($stream));
    fclose($stream);

    $result = app(QuestionImportService::class)->importQuestions($file, null);

    expect($result['success_count'])->toBe(1)
        ->and($result['failed_count'])->toBe(2)
        ->and($result['errors'][0])->toContain('Baris 3', 'ragam soal')
        ->and($result['errors'][1])->toContain('Baris 4', 'butir soal')
        ->and(Question::count())->toBe(1);
});

test('kolom wajib yang hilang dan file rusak tetap menghasilkan rekap', function () {
    $valid = (new QuestionsTemplateSheet)->array()[0];
    $headings = (new QuestionsTemplateSheet)->headings();
    $keyIndex = array_search('kunci_jawaban', $headings, true);
    unset($headings[$keyIndex], $valid[$keyIndex]);

    $stream = fopen('php://temp', 'w+');
    fputcsv($stream, array_values($headings));
    fputcsv($stream, array_values($valid));
    rewind($stream);
    $missingHeader = UploadedFile::fake()->createWithContent('tanpa-kunci.csv', stream_get_contents($stream));
    fclose($stream);

    $missingResult = app(QuestionImportService::class)->importQuestions($missingHeader, null);
    $brokenResult = app(QuestionImportService::class)->importQuestions(
        UploadedFile::fake()->createWithContent('rusak.xlsx', 'bukan file excel'),
        null
    );

    expect($missingResult['success_count'])->toBe(0)
        ->and($missingResult['failed_count'])->toBe(1)
        ->and($missingResult['errors'][0])->toContain('Baris 2', 'kunci jawaban')
        ->and($brokenResult['success_count'])->toBe(0)
        ->and($brokenResult['failed_count'])->toBe(1)
        ->and($brokenResult['errors'])->toHaveCount(1);
});

test('kunci impor yang menunjuk opsi kosong atau tidak ada ditolak', function () {
    $headings = (new QuestionsTemplateSheet)->headings();
    $valid = (new QuestionsTemplateSheet)->array()[0];
    $emptyOption = $valid;
    $emptyOption[9] = 'E';
    $unknownOption = $valid;
    $unknownOption[9] = 'Z';
    $lowercaseKey = $valid;
    $lowercaseKey[9] = 'b';

    $stream = fopen('php://temp', 'w+');
    foreach ([$headings, $emptyOption, $unknownOption, $lowercaseKey] as $row) {
        fputcsv($stream, $row);
    }
    rewind($stream);
    $file = UploadedFile::fake()->createWithContent('kunci-soal.csv', stream_get_contents($stream));
    fclose($stream);

    $result = app(QuestionImportService::class)->importQuestions($file, null);

    expect($result['success_count'])->toBe(1)
        ->and($result['failed_count'])->toBe(2)
        ->and($result['errors'][0])->toContain('Baris 2', 'opsi E yang kosong')
        ->and($result['errors'][1])->toContain('Baris 3', 'kunci jawaban')
        ->and(Question::count())->toBe(1)
        ->and(Question::first()->options()->where('is_correct', true)->count())->toBe(1);
});

function questionCsv(array ...$rows): UploadedFile
{
    $stream = fopen('php://temp', 'w+');
    foreach ([(new QuestionsTemplateSheet)->headings(), ...$rows] as $row) {
        fputcsv($stream, $row);
    }
    rewind($stream);

    return UploadedFile::fake()->createWithContent('soal.csv', stream_get_contents($stream));
}

test('soal di luar lingkup prodi ditolak dan prodi yang diizinkan diterima', function () {
    $manajemen = Prodi::where('name', 'Manajemen')->value('id');
    $akuntansi = Prodi::create(['name' => 'Akuntansi'])->id;
    $row = (new QuestionsTemplateSheet)->array()[0];

    $denied = app(QuestionImportService::class)->importQuestions(questionCsv($row), [$akuntansi]);
    expect($denied['success_count'])->toBe(0)
        ->and($denied['errors'][0])->toContain('di luar lingkup akses')
        ->and(Question::count())->toBe(0);

    $allowed = app(QuestionImportService::class)->importQuestions(questionCsv($row), [$manajemen]);
    expect($allowed['success_count'])->toBe(1);
});

test('pemeriksaan file tidak menyimpan soal dan melaporkan duplikat di dalam file', function () {
    $row = (new QuestionsTemplateSheet)->array()[0];
    $same = $row;
    $same[3] = '  '.mb_strtoupper($row[3]).'  ';

    $preview = app(QuestionImportService::class)->previewQuestions(questionCsv($row, $same), null);

    expect($preview['success_count'])->toBe(1)
        ->and($preview['duplicate_count'])->toBe(1)
        ->and($preview['duplicates'][0])->toContain('Baris 3', 'baris 2')
        ->and(Question::count())->toBe(0);
});

test('unggah ulang melewati soal yang sama kecuali diminta menyimpannya', function () {
    $service = app(QuestionImportService::class);
    $row = (new QuestionsTemplateSheet)->array()[0];
    $service->importQuestions(questionCsv($row), null);

    $again = $service->importQuestions(questionCsv($row), null);
    expect($again['success_count'])->toBe(0)
        ->and($again['failed_count'])->toBe(0)
        ->and($again['duplicate_count'])->toBe(1)
        ->and(Question::count())->toBe(1);

    $service->importQuestions(questionCsv($row), null, importDuplicates: true);
    expect(Question::count())->toBe(2);

    Question::query()->update(['is_active' => false]);
    expect($service->importQuestions(questionCsv($row), null)['success_count'])->toBe(1);
});

test('halaman bank soal memeriksa file dahulu, lalu menyimpan, dan menolak akun tanpa lingkup', function () {
    $row = (new QuestionsTemplateSheet)->array()[0];
    $broken = $row;
    $broken[2] = 'X';

    Volt::test('pages.dosen.question-bank')
        ->set('uploadedFile', questionCsv($row))
        ->call('import')
        ->assertForbidden();

    $this->actingAs(User::factory()->create(['prodi_id' => Prodi::where('name', 'Manajemen')->value('id')]));
    $page = Volt::test('pages.dosen.question-bank')
        ->set('uploadedFile', questionCsv($row, $broken))
        ->call('previewImport')
        ->assertSet('isPreview', true)
        ->assertSee('belum ada data yang disimpan')
        ->assertSee('Simpan Data yang Valid');
    expect(Question::count())->toBe(0);

    $page->call('downloadImportReport')->assertFileDownloaded('laporan-impor.csv');
    $page->call('import')->assertSet('isPreview', false)->assertSet('importResult.success_count', 1);
    expect(Question::count())->toBe(1);
});
