<?php

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Prodi;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Services\ExamAttemptService;
use Illuminate\Support\Facades\DB;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(now()->startOfSecond());
    $prodi = Prodi::create(['name' => 'Manajemen']);
    $subject = Subject::create(['name' => 'Manajemen Operasi', 'code' => 'MO']);
    $creator = User::factory()->create(['identifier' => 'dosen-timer', 'prodi_id' => $prodi->id]);
    $this->student = User::factory()->create(['identifier' => 'mahasiswa-timer', 'prodi_id' => $prodi->id]);
    $this->actingAs($this->student);

    $this->exam = Exam::create([
        'user_id' => $creator->id,
        'prodi_id' => $prodi->id,
        'title' => 'Ujian 100 Menit',
        'duration_minutes' => 100,
        'passing_grade' => 75,
        'start_time' => now()->subDay(),
        'end_time' => now()->addDay(),
    ]);
    $this->exam->rules()->create(['subject_id' => $subject->id, 'question_count' => 1]);
    $question = Question::create([
        'user_id' => $creator->id,
        'prodi_id' => $prodi->id,
        'subject_id' => $subject->id,
        'question_text' => 'Pertanyaan ujian untuk menguji timer?',
        'question_format' => 'A',
    ]);
    $question->options()->create(['option_text' => 'Benar', 'is_correct' => true]);
    $question->options()->create(['option_text' => 'Salah', 'is_correct' => false]);
    $this->question = $question;
});

test('waktu tidak berkurang di layar instruksi dan mulai hanya dicatat sekali', function () {
    $service = app(ExamAttemptService::class);
    $attempt = $service->startAttempt($this->exam, $this->student);

    expect($attempt->started_at)->toBeNull()
        ->and($service->timeState($attempt)['remaining_seconds'])->toBe(6000);

    $this->travel(15)->minutes();
    $begun = $service->beginAttempt($attempt);
    expect($begun->started_at->equalTo(now()))->toBeTrue()
        ->and($service->timeState($begun)['remaining_seconds'])->toBe(6000);

    $this->travel(20)->minutes();
    $begunAgain = $service->beginAttempt($attempt);
    expect($begunAgain->started_at->equalTo($begun->started_at))->toBeTrue()
        ->and($service->timeState($begunAgain)['remaining_seconds'])->toBe(4800);
});

test('halaman yang dibuka kembali memakai sisa waktu server dari attempt yang sama', function () {
    $attempt = ExamAttempt::create([
        'user_id' => $this->student->id,
        'exam_id' => $this->exam->id,
        'status' => 'in_progress',
        'started_at' => now()->subMinutes(25),
    ]);
    DB::table('attempt_question')->insert([
        'exam_attempt_id' => $attempt->id,
        'question_id' => $this->question->id,
        'order' => 1,
    ]);

    Volt::test('pages.mahasiswa.take-exam', ['exam' => $this->exam])
        ->assertSet('timeLeft', 4500);

    $this->travel(10)->minutes();
    auth()->logout();
    $this->actingAs($this->student);
    Volt::test('pages.mahasiswa.take-exam', ['exam' => $this->exam])
        ->assertSet('timeLeft', 3900);

    expect(ExamAttempt::where('exam_id', $this->exam->id)->count())->toBe(1)
        ->and($attempt->fresh()->started_at->equalTo(now()->subMinutes(35)))->toBeTrue();
});

test('pengumpulan otomatis dari timer hanya berlangsung setelah tenggat server', function () {
    $component = Volt::test('pages.mahasiswa.take-exam', ['exam' => $this->exam]);
    $attempt = ExamAttempt::firstOrFail();

    expect($attempt->started_at)->toBeNull();
    $component->call('beginExam');
    expect($attempt->fresh()->started_at)->not->toBeNull();

    $this->travel(99)->minutes();
    $component->call('finishAtDeadline');
    expect($attempt->fresh()->status)->toBe('in_progress');

    $this->travel(1)->minutes();
    $component->call('finishAtDeadline');
    expect($attempt->fresh()->status)->toBe('failed')
        ->and($attempt->fresh()->closure_reason)->toBe(ExamAttempt::REASON_TIMEOUT);
});

test('monitor menganggap attempt yang belum ditekan mulai sebagai belum memulai', function () {
    Role::create(['name' => 'Mahasiswa']);
    Role::create(['name' => 'Dosen']);
    $this->student->assignRole('Mahasiswa');
    app(ExamAttemptService::class)->startAttempt($this->exam, $this->student);
    $teacher = $this->exam->creator;
    $teacher->assignRole('Dosen');
    $this->actingAs($teacher);

    Volt::test('pages.dosen.exam-monitor', ['exam' => $this->exam])
        ->assertSet('stats.in_progress', 0)
        ->assertSet('stats.not_started', 1);
});
