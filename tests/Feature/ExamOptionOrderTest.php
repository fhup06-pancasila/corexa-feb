<?php

use App\Models\Exam;
use App\Models\Question;
use App\Models\User;
use App\Services\ExamAttemptService;
use Livewire\Volt\Volt;

beforeEach(function () {
    $prodi = \App\Models\Prodi::create(['name' => 'Teknik']);
    $subject = \App\Models\Subject::create(['name' => 'Algoritma', 'code' => 'ALG']);
    $creator = User::factory()->create(['identifier' => 'dosen-opsi', 'prodi_id' => $prodi->id]);
    $this->student = User::factory()->create(['identifier' => 'mahasiswa-opsi', 'prodi_id' => $prodi->id]);
    $this->actingAs($this->student);

    $this->exam = Exam::create([
        'user_id' => $creator->id,
        'prodi_id' => $prodi->id,
        'title' => 'Ujian Urutan Opsi',
        'duration_minutes' => 30,
        'passing_grade' => 75,
        'start_time' => now()->subDay(),
        'end_time' => now()->addDay(),
    ]);
    $this->exam->rules()->create(['subject_id' => $subject->id, 'question_count' => 2]);

    foreach ([1, 2] as $number) {
        $question = Question::create([
            'user_id' => $creator->id,
            'prodi_id' => $prodi->id,
            'subject_id' => $subject->id,
            'question_text' => "Soal {$number}",
            'question_format' => 'A',
        ]);
        foreach (range(1, 5) as $option) {
            $question->options()->create([
                'option_text' => "Soal {$number} opsi {$option}",
                'is_correct' => $option === 3,
            ]);
        }
    }
});

test('urutan opsi dan label tetap saat pindah soal dan membuka ulang attempt', function () {
    $service = app(ExamAttemptService::class);
    $component = Volt::test('pages.mahasiswa.take-exam', ['exam' => $this->exam]);
    $attempt = $component->get('attempt');
    $question = $component->get('currentQuestion');
    $firstOrder = $question->options->pluck('id')->all();
    $firstOption = $question->options->first();

    $component->assertSee('A. '.$firstOption->option_text)
        ->call('nextQuestion')
        ->call('previousQuestion');

    expect($component->get('currentQuestion')->options->pluck('id')->all())->toBe($firstOrder);

    $reopened = Volt::test('pages.mahasiswa.take-exam', ['exam' => $this->exam]);
    expect($reopened->get('attempt')->id)->toBe($attempt->id)
        ->and($reopened->get('currentQuestion')->options->pluck('id')->all())->toBe($firstOrder)
        ->and($service->orderedOptions($attempt, $question->fresh())->pluck('id')->all())->toBe($firstOrder);

    $correctOption = $question->options->firstWhere('is_correct', true);
    $correctPosition = array_search($correctOption->id, $firstOrder, true);
    $reopened->assertSee(chr(65 + $correctPosition).'. '.$correctOption->option_text);
    $service->beginAttempt($attempt);
    $reopened->call('saveAnswer', $question->id, $correctOption->id);
    expect($attempt->answers()->where('question_id', $question->id)->value('question_option_id'))
        ->toBe($correctOption->id);
});

test('attempt berbeda dapat memperoleh urutan opsi berbeda', function () {
    $service = app(ExamAttemptService::class);
    $question = Question::firstOrFail();
    $orders = [];

    foreach (range(1, 8) as $number) {
        $attempt = $service->startAttempt($this->exam, $this->student);
        $orders[] = $service->orderedOptions($attempt, $question)->pluck('id')->implode(',');
    }

    expect(count(array_unique($orders)))->toBeGreaterThan(1);
});
