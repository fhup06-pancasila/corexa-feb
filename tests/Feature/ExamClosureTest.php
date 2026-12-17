<?php

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Prodi;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Services\ExamAttemptService;
use Livewire\Volt\Volt;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->travelTo(now()->startOfSecond());
    $prodi = Prodi::create(['name' => 'Arsitektur']);
    $subject = Subject::create(['name' => 'Struktur', 'code' => 'STR']);
    $this->teacher = User::factory()->create(['identifier' => 'dosen-penutupan', 'prodi_id' => $prodi->id]);
    $this->student = User::factory()->create(['identifier' => 'mahasiswa-penutupan', 'prodi_id' => $prodi->id]);
    $this->actingAs($this->student);

    $this->exam = Exam::create([
        'user_id' => $this->teacher->id,
        'prodi_id' => $prodi->id,
        'title' => 'Ujian Penutupan',
        'duration_minutes' => 30,
        'passing_grade' => 75,
        'start_time' => now()->subDay(),
        'end_time' => now()->addDay(),
    ]);
    $this->exam->rules()->create(['subject_id' => $subject->id, 'question_count' => 1]);
    $question = Question::create([
        'user_id' => $this->teacher->id,
        'prodi_id' => $prodi->id,
        'subject_id' => $subject->id,
        'question_text' => 'Soal untuk menguji alasan penutupan',
        'question_format' => 'A',
    ]);
    $this->correctOption = $question->options()->create(['option_text' => 'Benar', 'is_correct' => true]);
    $question->options()->create(['option_text' => 'Salah', 'is_correct' => false]);
    $this->service = app(ExamAttemptService::class);
    $this->attempt = $this->service->startAttempt($this->exam, $this->student);
});

test('submit manual hanya sesudah mulai dan penutupan berulang tidak mengubah hasil', function () {
    expect(fn () => $this->service->submitAndCalculateScore($this->attempt))
        ->toThrow(HttpException::class, 'Ujian belum dimulai.');

    $this->service->beginAttempt($this->attempt);
    $this->service->saveAnswer($this->attempt, $this->correctOption->question_id, $this->correctOption->id);
    $closed = $this->service->submitAndCalculateScore($this->attempt);
    $submittedAt = $closed->submitted_at;

    expect($closed->status)->toBe('passed')
        ->and($closed->score)->toBe(100)
        ->and($closed->closure_reason)->toBe(ExamAttempt::REASON_MANUAL);

    $this->travel(31)->minutes();
    $this->service->submitAndCalculateScore($this->attempt);
    $this->service->finishExpiredAttempt($this->attempt);
    expect($this->attempt->fresh()->submitted_at->equalTo($submittedAt))->toBeTrue()
        ->and($this->attempt->fresh()->closure_reason)->toBe(ExamAttempt::REASON_MANUAL)
        ->and($this->attempt->fresh()->score)->toBe(100);
});

test('auto-submit menunggu tenggat server dan menyimpan alasan waktu habis', function () {
    $this->service->beginAttempt($this->attempt);
    $this->service->saveAnswer($this->attempt, $this->correctOption->question_id, $this->correctOption->id);

    $this->travel(29)->minutes();
    expect($this->service->finishExpiredAttempt($this->attempt)->status)->toBe('in_progress')
        ->and($this->attempt->fresh()->closure_reason)->toBeNull();

    $this->travel(1)->minute();
    $closed = $this->service->finishExpiredAttempt($this->attempt);
    expect($closed->status)->toBe('passed')
        ->and($closed->score)->toBe(100)
        ->and($closed->closure_reason)->toBe(ExamAttempt::REASON_TIMEOUT);

    Volt::test('pages.mahasiswa.exam-result', ['attempt' => $closed])
        ->assertSee('Waktu ujian habis');

    Role::create(['name' => 'Admin']);
    Role::create(['name' => 'Mahasiswa']);
    $this->student->assignRole('Mahasiswa');
    $this->teacher->assignRole('Admin');
    $this->actingAs($this->teacher);
    Volt::test('pages.mahasiswa.exam-result', ['attempt' => $closed])
        ->assertSee('Waktu ujian habis');
    Volt::test('pages.dosen.exam-monitor', ['exam' => $this->exam])
        ->assertSee('Waktu ujian habis');
});

test('submit manual yang terlambat tercatat sebagai waktu habis', function () {
    $this->service->beginAttempt($this->attempt);
    $this->travel(30)->minutes();

    $closed = $this->service->submitAndCalculateScore($this->attempt);
    expect($closed->closure_reason)->toBe(ExamAttempt::REASON_TIMEOUT)
        ->and($closed->status)->toBe('failed');
});

test('pelanggaran mencatat penyebab dan waktu, menolak duplikat, dan tidak pernah menutup ujian', function () {
    $this->service->beginAttempt($this->attempt);

    $first = $this->service->recordViolation($this->attempt, 'tab_hidden', 'event-tab-001');
    expect($first['recorded'])->toBeTrue()
        ->and($first['attempt']->violation_count)->toBe(1)
        ->and($first['attempt']->status)->toBe('in_progress');

    $duplicate = $this->service->recordViolation($this->attempt, 'fullscreen_exit', 'event-tab-001');
    $pairedEvent = $this->service->recordViolation($this->attempt, 'fullscreen_exit', 'event-fullscreen-001');
    expect($duplicate['recorded'])->toBeFalse()
        ->and($pairedEvent['recorded'])->toBeFalse()
        ->and($this->attempt->fresh()->violation_count)->toBe(1)
        ->and($this->attempt->violations()->count())->toBe(1);

    $this->travel(4)->seconds();
    $second = $this->service->recordViolation($this->attempt, 'fullscreen_exit', 'event-fullscreen-002');
    expect($second['recorded'])->toBeTrue()
        ->and($second['attempt']->violation_count)->toBe(2)
        ->and($second['attempt']->closure_reason)->toBeNull()
        ->and($second['attempt']->status)->toBe('in_progress');

    $events = DB::table('exam_attempt_violations')->where('exam_attempt_id', $this->attempt->id)->orderBy('id')->get();
    expect($events)->toHaveCount(2)
        ->and($events[0]->cause)->toBe('tab_hidden')
        ->and($events[1]->cause)->toBe('fullscreen_exit')
        ->and($events[0]->occurred_at)->not->toBeNull()
        ->and($events[1]->occurred_at)->not->toBeNull();
});

test('pelanggaran setelah tenggat mengikuti penutupan timeout tanpa menambah hitungan', function () {
    $this->service->beginAttempt($this->attempt);
    $this->travel(30)->minutes();

    $result = $this->service->recordViolation($this->attempt, 'tab_hidden', 'event-expired-001');
    expect($result['recorded'])->toBeFalse()
        ->and($result['attempt']->closure_reason)->toBe(ExamAttempt::REASON_TIMEOUT)
        ->and($result['attempt']->violation_count)->toBe(0)
        ->and($this->attempt->violations()->count())->toBe(0);
});

test('endpoint pelanggaran menolak attempt peserta lain', function () {
    $this->service->beginAttempt($this->attempt);
    $otherStudent = User::factory()->create(['identifier' => 'mahasiswa-lain', 'prodi_id' => $this->student->prodi_id]);
    $this->actingAs($otherStudent);

    expect(fn () => $this->service->recordViolation($this->attempt, 'tab_hidden', 'event-other-001'))
        ->toThrow(HttpException::class);
    expect($this->attempt->fresh()->violation_count)->toBe(0);
});

test('aksi Livewire mencatat pelanggaran pertama tanpa menutup halaman ujian', function () {
    $this->service->beginAttempt($this->attempt);

    Volt::test('pages.mahasiswa.take-exam', ['exam' => $this->exam])
        ->call('violationOccurred', 'tab_hidden', 'event-livewire-001')
        ->assertSet('violationCount', 1)
        ->assertNoRedirect();

    expect($this->attempt->fresh()->status)->toBe('in_progress')
        ->and($this->attempt->violations()->first()->cause)->toBe('tab_hidden');
});
