<?php

use App\Models\Exam;
use App\Models\Prodi;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Services\ExamAttemptService;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $prodi = Prodi::create(['name' => 'Akuntansi']);
    $subject = Subject::create(['name' => 'Audit', 'code' => 'AUD']);
    $teacher = User::factory()->create(['identifier' => 'dosen-kunci', 'prodi_id' => $prodi->id]);
    $this->student = User::factory()->create(['identifier' => 'mahasiswa-kunci', 'prodi_id' => $prodi->id]);
    $this->actingAs($teacher);

    $this->exam = Exam::create([
        'user_id' => $teacher->id,
        'prodi_id' => $prodi->id,
        'title' => 'Ujian Histori Kunci',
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

test('isi soal opsi kunci dan penghapusan soal terpakai ditolak', function () {
    expect(fn () => $this->question->update(['question_text' => 'Teks diubah sesudah dipakai']))
        ->toThrow(ValidationException::class);
    expect(fn () => $this->correct->update(['is_correct' => false]))
        ->toThrow(ValidationException::class);
    expect(fn () => $this->wrong->update(['option_text' => 'Opsi diubah']))
        ->toThrow(ValidationException::class);
    expect(fn () => $this->question->options()->create(['option_text' => 'Opsi baru', 'is_correct' => false]))
        ->toThrow(ValidationException::class);
    expect(fn () => $this->wrong->delete())->toThrow(ValidationException::class);
    expect(fn () => $this->question->delete())->toThrow(ValidationException::class);

    expect($this->question->fresh()->question_text)->toBe('Soal lama dengan kunci tetap')
        ->and($this->question->options()->count())->toBe(2)
        ->and($this->correct->fresh()->is_correct)->toBeTrue()
        ->and($this->attempt->questions()->count())->toBe(1);
});

test('bank soal menolak edit dan hapus soal terpakai lalu dapat mengarsipkannya', function () {
    $component = Volt::test('pages.dosen.question-bank');
    $component->call('openEditModal', $this->question->id)->assertHasErrors('question');
    $component->call('deleteQuestion', $this->question->id)->assertHasErrors('question');
    $component->call('archiveQuestion', $this->question->id);

    expect($this->question->fresh()->is_active)->toBeFalse()
        ->and($this->attempt->questions()->first()->id)->toBe($this->question->id);
});

test('soal pengganti dipakai sesi baru sementara hasil sesi lama tetap memakai kunci lama', function () {
    $this->actingAs($this->student);
    $this->service->beginAttempt($this->attempt);
    $this->service->saveAnswer($this->attempt, $this->question->id, $this->correct->id);

    $this->question->update(['is_active' => false]);
    $replacement = Question::create([
        'user_id' => $this->question->user_id,
        'prodi_id' => $this->question->prodi_id,
        'subject_id' => $this->question->subject_id,
        'question_text' => 'Soal pengganti dengan kunci baru',
        'question_format' => 'A',
    ]);
    $replacement->options()->create(['option_text' => 'Kunci baru', 'is_correct' => true]);
    $replacement->options()->create(['option_text' => 'Pengecoh', 'is_correct' => false]);

    $newAttempt = $this->service->startAttempt($this->exam, $this->student);
    expect($newAttempt->questions()->first()->id)->toBe($replacement->id);

    $this->service->submitAndCalculateScore($this->attempt);
    expect($this->attempt->fresh()->score)->toBe(100)
        ->and($this->attempt->answers()->first()->question_option_id)->toBe($this->correct->id)
        ->and($this->question->fresh()->options()->where('is_correct', true)->value('id'))->toBe($this->correct->id);
});
