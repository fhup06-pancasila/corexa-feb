<?php

use App\Models\Exam;
use App\Models\Prodi;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Services\ExamAttemptService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Volt\Volt;

beforeEach(function () {
    $prodi = Prodi::create(['name' => 'Akuntansi']);
    $subject = Subject::create(['name' => 'Audit', 'code' => 'AUD']);
    $teacher = User::factory()->create(['identifier' => 'dosen-salinan', 'prodi_id' => $prodi->id]);
    $this->student = User::factory()->create(['identifier' => 'mahasiswa-salinan', 'prodi_id' => $prodi->id]);
    $this->actingAs($teacher);

    $this->exam = Exam::create([
        'user_id' => $teacher->id,
        'prodi_id' => $prodi->id,
        'title' => 'Ujian Salinan Kunci',
        'duration_minutes' => 30,
        'passing_grade' => 75,
        'start_time' => now()->subDay(),
        'end_time' => now()->addDay(),
    ]);
    $this->exam->rules()->create(['subject_id' => $subject->id, 'question_count' => 1]);

    $this->question = Question::create([
        'user_id' => $teacher->id,
        'prodi_id' => $prodi->id,
        'subject_id' => $subject->id,
        'question_text' => 'Soal lama dengan kunci tetap',
        'question_format' => 'A',
    ]);
    $this->correct = $this->question->options()->create(['option_text' => 'Jawaban benar', 'is_correct' => true]);
    $this->wrong = $this->question->options()->create(['option_text' => 'Jawaban salah', 'is_correct' => false]);

    $this->service = app(ExamAttemptService::class);
    $this->attempt = $this->service->startAttempt($this->exam, $this->student);
});

test('kunci disalin ke attempt saat soal dibagikan', function () {
    $pivot = DB::table('attempt_question')->where('exam_attempt_id', $this->attempt->id)->first();

    expect((int) $pivot->correct_option_id)->toBe($this->correct->id)
        ->and((bool) $pivot->key_valid)->toBeTrue();
});

test('perubahan kunci langsung di database setelah ujian tidak mengubah skor dan terdeteksi', function () {
    $this->actingAs($this->student);
    $this->service->beginAttempt($this->attempt);
    $this->service->saveAnswer($this->attempt, $this->question->id, $this->correct->id);
    $closed = $this->service->submitAndCalculateScore($this->attempt);
    expect($closed->score)->toBe(100);

    // Melewati penguncian aplikasi, seperti edit lewat phpMyAdmin.
    DB::table('question_options')->where('id', $this->correct->id)->update(['is_correct' => false]);
    DB::table('question_options')->where('id', $this->wrong->id)->update(['is_correct' => true]);

    $row = $this->service->scoreBreakdown($closed)->first();
    expect($row['is_correct'])->toBeTrue()
        ->and($row['correct_option_id'])->toBe($this->correct->id)
        ->and($row['key_changed'])->toBeTrue();

    expect(Artisan::call('exam:audit-scores'))->toBe(1);
    expect(Artisan::output())->toContain('1 kunci di bank soal berubah sejak ujian')
        ->not->toContain('seharusnya');
});

test('attempt lama tanpa salinan kunci tetap dinilai dengan kunci bank soal', function () {
    DB::table('attempt_question')->where('exam_attempt_id', $this->attempt->id)
        ->update(['correct_option_id' => null, 'key_valid' => null]);
    DB::table('question_options')->where('id', $this->correct->id)->update(['is_correct' => false]);
    DB::table('question_options')->where('id', $this->wrong->id)->update(['is_correct' => true]);

    $row = $this->service->scoreBreakdown($this->attempt)->first();
    expect($row['correct_option_id'])->toBe($this->wrong->id)
        ->and($row['key_snapshot'])->toBeFalse()
        ->and($row['key_changed'])->toBeFalse();
});

test('audit skor bersih untuk ujian yang dinilai normal', function () {
    $this->actingAs($this->student);
    $this->service->beginAttempt($this->attempt);
    $this->service->saveAnswer($this->attempt, $this->question->id, $this->wrong->id);
    $this->service->submitAndCalculateScore($this->attempt);

    expect(Artisan::call('exam:audit-scores'))->toBe(0);
    expect(Artisan::output())->toContain('Tanpa temuan: 1 (100%)');
});
