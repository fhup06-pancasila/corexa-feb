<?php

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Prodi;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Services\ExamAttemptService;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $prodi = Prodi::create(['name' => 'Teknik Mesin']);
    $subject = Subject::create(['name' => 'Mekanika', 'code' => 'MEK']);
    $teacher = User::factory()->create(['identifier' => 'dosen-skor', 'prodi_id' => $prodi->id]);
    $this->student = User::factory()->create(['identifier' => 'mahasiswa-skor', 'prodi_id' => $prodi->id]);
    $this->actingAs($this->student);

    $this->exam = Exam::create([
        'user_id' => $teacher->id,
        'prodi_id' => $prodi->id,
        'title' => 'Ujian Penilaian',
        'duration_minutes' => 30,
        'passing_grade' => 75,
        'start_time' => now()->subDay(),
        'end_time' => now()->addDay(),
    ]);
    $this->exam->rules()->create(['subject_id' => $subject->id, 'question_count' => 5]);

    $this->questions = [];
    foreach (['benar', 'salah', 'kosong', 'tanpa_kunci', 'dua_kunci'] as $kind) {
        $question = Question::create([
            'user_id' => $teacher->id,
            'prodi_id' => $prodi->id,
            'subject_id' => $subject->id,
            'question_text' => "Pertanyaan {$kind} untuk penilaian",
            'question_format' => 'A',
        ]);
        $question->options()->create([
            'option_text' => "Pilihan pertama {$kind}",
            'is_correct' => $kind !== 'tanpa_kunci',
        ]);
        $question->options()->create([
            'option_text' => "Pilihan kedua {$kind}",
            'is_correct' => $kind === 'dua_kunci',
        ]);
        $this->questions[$kind] = $question;
    }

    $this->service = app(ExamAttemptService::class);
});

test('setiap soal dinilai sekali dan soal kosong atau kunci bermasalah bernilai salah', function () {
    $attempt = $this->service->startAttempt($this->exam, $this->student);
    $this->service->beginAttempt($attempt);
    $this->service->saveAnswer($attempt, $this->questions['benar']->id, $this->questions['benar']->options[0]->id);
    $this->service->saveAnswer($attempt, $this->questions['salah']->id, $this->questions['salah']->options[1]->id);
    $this->service->saveAnswer($attempt, $this->questions['tanpa_kunci']->id, $this->questions['tanpa_kunci']->options[0]->id);
    $this->service->saveAnswer($attempt, $this->questions['dua_kunci']->id, $this->questions['dua_kunci']->options[0]->id);

    $rows = $this->service->scoreBreakdown($attempt)->keyBy('question_id');
    expect($rows)->toHaveCount(5)
        ->and($rows[$this->questions['benar']->id]['is_correct'])->toBeTrue()
        ->and($rows[$this->questions['salah']->id]['is_correct'])->toBeFalse()
        ->and($rows[$this->questions['kosong']->id]['selected_option_id'])->toBeNull()
        ->and($rows[$this->questions['kosong']->id]['is_correct'])->toBeFalse()
        ->and($rows[$this->questions['tanpa_kunci']->id]['key_issue'])->toBeTrue()
        ->and($rows[$this->questions['dua_kunci']->id]['key_issue'])->toBeTrue()
        ->and($rows[$this->questions['dua_kunci']->id]['correct_option_id'])->toBeNull()
        ->and($rows->where('is_correct', true))->toHaveCount(1);

    // Arsip dan soal pengganti tidak mengubah kunci pada attempt yang sudah dibuat.
    $this->questions['benar']->update(['is_active' => false]);
    $replacement = Question::create([
        'user_id' => $this->questions['benar']->user_id,
        'prodi_id' => $this->questions['benar']->prodi_id,
        'subject_id' => $this->questions['benar']->subject_id,
        'question_text' => 'Soal pengganti setelah attempt dimulai',
        'question_format' => 'A',
    ]);
    $replacement->options()->create(['option_text' => 'Kunci soal pengganti', 'is_correct' => true]);

    $this->service->submitAndCalculateScore($attempt);
    $saved = $attempt->fresh();
    $reopenedRows = $this->service->scoreBreakdown($saved)->keyBy('question_id');
    expect($saved->score)->toBe(20)
        ->and($saved->status)->toBe('failed')
        ->and($reopenedRows->where('is_correct', true))->toHaveCount(1)
        ->and($reopenedRows->has($replacement->id))->toBeFalse()
        ->and($reopenedRows[$this->questions['benar']->id]['correct_option_id'])->toBe($this->questions['benar']->options[0]->id);
});

test('semua soal yang valid dan dijawab benar menghasilkan tepat 100', function () {
    $attempt = ExamAttempt::create([
        'user_id' => $this->student->id,
        'exam_id' => $this->exam->id,
        'status' => 'in_progress',
    ]);
    foreach (['benar', 'salah'] as $index => $kind) {
        DB::table('attempt_question')->insert([
            'exam_attempt_id' => $attempt->id,
            'question_id' => $this->questions[$kind]->id,
            'order' => $index + 1,
        ]);
    }
    $this->service->beginAttempt($attempt);
    foreach (['benar', 'salah'] as $kind) {
        $this->service->saveAnswer($attempt, $this->questions[$kind]->id, $this->questions[$kind]->options[0]->id);
    }

    $this->service->submitAndCalculateScore($attempt);
    expect($attempt->fresh()->score)->toBe(100)
        ->and($this->service->scoreBreakdown($attempt)->where('is_correct', true))->toHaveCount(2);
});
