<?php

use App\Models\Prodi;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->prodi = Prodi::create(['name' => 'Manajemen']);
    $this->subject = Subject::create(['name' => 'Manajemen Operasi', 'code' => 'MO']);
    $this->actingAs(User::factory()->create(['identifier' => 'dosen-form', 'prodi_id' => $this->prodi->id]));
});

test('form manual menolak indeks kunci di luar opsi dan opsi benar yang kosong', function () {
    $base = Volt::test('pages.dosen.question-bank')
        ->set('form.prodi_id', $this->prodi->id)
        ->set('form.subject_id', $this->subject->id)
        ->set('form.question_text', 'Pertanyaan pilihan ganda untuk mahasiswa?')
        ->set('form.options', [['text' => 'Pilihan pertama'], ['text' => 'Pilihan kedua']]);

    $base->set('form.correct_option_index', 3)
        ->call('saveQuestion')
        ->assertHasErrors(['form.correct_option_index']);

    expect(Question::count())->toBe(0);

    $base->set('form.correct_option_index', 1)
        ->set('form.options.1.text', '   ')
        ->call('saveQuestion')
        ->assertHasErrors(['form.correct_option_index']);

    expect(Question::count())->toBe(0);
});

test('form manual menyimpan tepat satu opsi benar', function () {
    Volt::test('pages.dosen.question-bank')
        ->set('form.prodi_id', $this->prodi->id)
        ->set('form.subject_id', $this->subject->id)
        ->set('form.question_text', 'Pertanyaan pilihan ganda untuk mahasiswa?')
        ->set('form.options', [['text' => 'Pilihan pertama'], ['text' => 'Pilihan kedua']])
        ->set('form.correct_option_index', 1)
        ->call('saveQuestion')
        ->assertHasNoErrors();

    expect(Question::count())->toBe(1)
        ->and(Question::first()->options()->count())->toBe(2)
        ->and(Question::first()->options()->where('is_correct', true)->count())->toBe(1)
        ->and(Question::first()->options()->where('is_correct', true)->first()->option_text)->toBe('Pilihan kedua');
});

test('edit soal dengan indeks kunci tidak valid tidak mengubah opsi benar yang tersimpan', function () {
    $question = Question::create([
        'user_id' => auth()->id(),
        'prodi_id' => $this->prodi->id,
        'subject_id' => $this->subject->id,
        'question_text' => 'Pertanyaan pilihan ganda yang sudah tersimpan?',
        'question_format' => 'A',
    ]);
    $question->options()->create(['option_text' => 'Pilihan pertama', 'is_correct' => true]);
    $question->options()->create(['option_text' => 'Pilihan kedua', 'is_correct' => false]);

    Volt::test('pages.dosen.question-bank')
        ->call('openEditModal', $question->id)
        ->set('form.correct_option_index', 5)
        ->call('updateQuestion')
        ->assertHasErrors(['form.correct_option_index']);

    expect($question->options()->count())->toBe(2)
        ->and($question->options()->where('is_correct', true)->count())->toBe(1)
        ->and($question->options()->where('is_correct', true)->first()->option_text)->toBe('Pilihan pertama');
});
