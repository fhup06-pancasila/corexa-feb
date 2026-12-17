<?php

use App\Models\Exam;
use App\Models\Prodi;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Services\ExamAttemptService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Volt\Volt;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $prodi = Prodi::create(['name' => 'Teknik Informatika']);
    $subject = Subject::create(['name' => 'Basis Data', 'code' => 'BD']);
    $teacher = User::factory()->create(['identifier' => 'dosen-jawaban', 'prodi_id' => $prodi->id]);
    $this->student = User::factory()->create(['identifier' => 'mahasiswa-jawaban', 'prodi_id' => $prodi->id]);
    $this->otherStudent = User::factory()->create(['identifier' => 'mahasiswa-lain', 'prodi_id' => $prodi->id]);
    $this->actingAs($this->student);

    $this->exam = Exam::create([
        'user_id' => $teacher->id,
        'prodi_id' => $prodi->id,
        'title' => 'Ujian Jawaban',
        'duration_minutes' => 30,
        'passing_grade' => 75,
        'start_time' => now()->subDay(),
        'end_time' => now()->addDay(),
    ]);
    $this->exam->rules()->create(['subject_id' => $subject->id, 'question_count' => 1]);

    foreach ([1, 2] as $number) {
        $question = Question::create([
            'user_id' => $teacher->id,
            'prodi_id' => $prodi->id,
            'subject_id' => $subject->id,
            'question_text' => "Soal {$number}",
            'question_format' => 'A',
        ]);
        $question->options()->create(['option_text' => 'Benar', 'is_correct' => true]);
        $question->options()->create(['option_text' => 'Salah', 'is_correct' => false]);
    }

    $this->service = app(ExamAttemptService::class);
    $this->attempt = $this->service->startAttempt($this->exam, $this->student);
    $this->question = $this->attempt->questions->first();
    $this->optionIds = $this->question->options->pluck('id')->all();
});

test('jawaban hanya dapat disimpan setelah ujian dimulai dan sebelum tenggat', function () {
    $save = fn () => $this->service->saveAnswer($this->attempt, $this->question->id, $this->optionIds[0]);

    expect($save)->toThrow(HttpException::class, 'Sesi ujian tidak aktif.');
    $this->service->beginAttempt($this->attempt);
    $save();

    $this->travel(30)->minutes();
    expect($save)->toThrow(HttpException::class, 'Waktu ujian telah habis.');
    expect($this->attempt->answers()->count())->toBe(1);
});

test('pemilik, soal attempt, dan opsi soal diverifikasi di server', function () {
    $this->service->beginAttempt($this->attempt);
    $otherQuestion = Question::whereKeyNot($this->question->id)->firstOrFail();
    $otherOption = $otherQuestion->options->firstOrFail();

    $this->actingAs($this->otherStudent);
    expect(fn () => $this->service->saveAnswer($this->attempt, $this->question->id, $this->optionIds[0]))
        ->toThrow(HttpException::class, 'Sesi ujian bukan milik Anda.');

    $this->actingAs($this->student);
    expect(fn () => $this->service->saveAnswer($this->attempt, $otherQuestion->id, $otherOption->id))
        ->toThrow(HttpException::class, 'Soal tidak termasuk dalam sesi ujian.');
    expect(fn () => $this->service->saveAnswer($this->attempt, $this->question->id, $otherOption->id))
        ->toThrow(HttpException::class, 'Pilihan jawaban tidak sesuai dengan soal.');
    expect($this->attempt->answers()->count())->toBe(0);
});

test('pengiriman ulang aman, jawaban dapat diganti sekali, dan status selesai menutup perubahan', function () {
    $this->service->beginAttempt($this->attempt);
    $first = $this->service->saveAnswer($this->attempt, $this->question->id, $this->optionIds[0]);
    $this->travel(1)->minute();
    $repeated = $this->service->saveAnswer($this->attempt, $this->question->id, $this->optionIds[0]);

    expect($repeated->id)->toBe($first->id)
        ->and($repeated->updated_at->equalTo($first->updated_at))->toBeTrue();

    $changed = $this->service->saveAnswer($this->attempt, $this->question->id, $this->optionIds[1]);
    expect($changed->id)->toBe($first->id)
        ->and($changed->question_option_id)->toBe($this->optionIds[1])
        ->and($this->attempt->answers()->count())->toBe(1);

    expect(fn () => DB::table('student_answers')->insert([
        'exam_attempt_id' => $this->attempt->id,
        'question_id' => $this->question->id,
        'question_option_id' => $this->optionIds[0],
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    $staleAttempt = $this->attempt->fresh();
    $this->service->submitAndCalculateScore($this->attempt);
    expect(fn () => $this->service->saveAnswer($staleAttempt, $this->question->id, $this->optionIds[0]))
        ->toThrow(HttpException::class, 'Sesi ujian tidak aktif.');
    expect($this->attempt->answers()->first()->question_option_id)->toBe($this->optionIds[1]);
});

test('jawaban yang dikirim tepat sebelum submit ikut dalam nilai', function () {
    $this->service->beginAttempt($this->attempt);
    $correctOption = $this->question->options->firstWhere('is_correct', true);
    $component = Volt::test('pages.mahasiswa.take-exam', ['exam' => $this->exam]);

    $component->call('saveAnswer', $this->question->id, $correctOption->id)
        ->assertSet('studentAnswers.'.$this->question->id, $correctOption->id)
        ->call('submitExam');

    expect($this->attempt->fresh()->score)->toBe(100)
        ->and($this->attempt->answers()->count())->toBe(1);
});
