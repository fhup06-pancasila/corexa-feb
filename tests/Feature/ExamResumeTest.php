<?php

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Prodi;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Services\ExamAttemptService;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->travelTo(now()->startOfSecond());
    $prodi = Prodi::create(['name' => 'Sistem Informasi']);
    $subject = Subject::create(['name' => 'Pemrograman', 'code' => 'PRG']);
    $teacher = User::factory()->create(['identifier' => 'dosen-resume', 'prodi_id' => $prodi->id]);
    $this->student = User::factory()->create(['identifier' => 'mahasiswa-resume', 'prodi_id' => $prodi->id]);
    $this->actingAs($this->student);

    $this->exam = Exam::create([
        'user_id' => $teacher->id,
        'prodi_id' => $prodi->id,
        'title' => 'Ujian Lanjutkan Sesi',
        'duration_minutes' => 30,
        'passing_grade' => 75,
        'start_time' => now()->subDay(),
        'end_time' => now()->addDay(),
    ]);
    $this->exam->rules()->create(['subject_id' => $subject->id, 'question_count' => 1]);
    $question = Question::create([
        'user_id' => $teacher->id,
        'prodi_id' => $prodi->id,
        'subject_id' => $subject->id,
        'question_text' => 'Soal untuk dilanjutkan',
        'question_format' => 'A',
    ]);
    foreach (range(1, 4) as $number) {
        $question->options()->create([
            'option_text' => "Opsi {$number}",
            'is_correct' => $number === 2,
        ]);
    }
    $this->question = $question;
    $this->service = app(ExamAttemptService::class);
});

test('login ulang melanjutkan attempt dengan soal jawaban urutan opsi dan sisa waktu yang sama', function () {
    $attempt = $this->service->resumeOrStartAttempt($this->exam, $this->student);
    $this->service->beginAttempt($attempt);
    $correctOption = $this->question->options->firstWhere('is_correct', true);
    $this->service->saveAnswer($attempt, $this->question->id, $correctOption->id);
    $optionOrder = $this->service->orderedOptions($attempt, $this->question)->pluck('id')->all();

    $this->travel(5)->minutes();
    auth()->logout();
    $this->actingAs($this->student);

    Volt::test('pages.mahasiswa.exam-list')
        ->assertSee('Lanjutkan ujian')
        ->assertDontSee('Kerjakan Ujian');

    $page = Volt::test('pages.mahasiswa.take-exam', ['exam' => $this->exam]);
    expect($page->get('attempt')->id)->toBe($attempt->id)
        ->and($page->get('timeLeft'))->toBe(1500)
        ->and($page->get('questions')->pluck('id')->all())->toBe([$this->question->id])
        ->and($page->get('currentQuestion')->options->pluck('id')->all())->toBe($optionOrder)
        ->and($page->get('studentAnswers')[$this->question->id])->toBe($correctOption->id)
        ->and(ExamAttempt::where('exam_id', $this->exam->id)->count())->toBe(1);
});

test('sesi yang habis saat offline diselesaikan dan tidak membuat attempt baru', function () {
    $attempt = $this->service->resumeOrStartAttempt($this->exam, $this->student);
    $this->service->beginAttempt($attempt);
    $correctOption = $this->question->options->firstWhere('is_correct', true);
    $this->service->saveAnswer($attempt, $this->question->id, $correctOption->id);

    $this->travel(31)->minutes();
    Volt::test('pages.mahasiswa.exam-list')
        ->assertDontSee('Lanjutkan ujian')
        ->assertSee('Lihat Hasil');

    expect($attempt->fresh()->status)->toBe('passed')
        ->and($attempt->fresh()->score)->toBe(100)
        ->and($attempt->fresh()->closure_reason)->toBe(ExamAttempt::REASON_TIMEOUT);

    Volt::test('pages.mahasiswa.take-exam', ['exam' => $this->exam])
        ->assertRedirect(route('mahasiswa.exams.result', $attempt));

    expect(ExamAttempt::where('exam_id', $this->exam->id)->count())->toBe(1);
});
