<?php

use App\Models\Exam;
use App\Models\Prodi;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Services\ExamService;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->prodi = Prodi::create(['name' => 'Manajemen']);
    $this->subject = Subject::create(['name' => 'Manajemen Operasi', 'code' => 'MO']);
    Role::firstOrCreate(['name' => 'Dosen']);
    $teacher = User::factory()->create(['identifier' => 'dosen-durasi', 'prodi_id' => $this->prodi->id]);
    $teacher->assignRole('Dosen');
    $this->actingAs($teacher);

    Question::create([
        'user_id' => auth()->id(),
        'prodi_id' => $this->prodi->id,
        'subject_id' => $this->subject->id,
        'question_text' => 'Contoh soal untuk memvalidasi paket ujian?',
        'question_format' => 'A',
    ]);
});

test('form ujian hanya menerima durasi 100 menit saat membuat dan mengubah ujian', function () {
    $component = Volt::test('pages.dosen.exam-builder')
        ->call('openCreateModal')
        ->assertSet('form.duration_minutes', 100)
        ->set('form.title', 'Ujian Komprehensif')
        ->set('form.prodi_id', $this->prodi->id)
        ->set('form.start_time', now()->addDay()->format('Y-m-d\TH:i'))
        ->set('form.end_time', now()->addDays(2)->format('Y-m-d\TH:i'))
        ->set('form.rules', [['subject_id' => $this->subject->id, 'question_count' => 1]]);

    $component->set('form.duration_minutes', 60)
        ->call('save')
        ->assertHasErrors(['form.duration_minutes']);
    expect(Exam::count())->toBe(0);

    $component->set('form.duration_minutes', 100)
        ->call('save')
        ->assertHasNoErrors();

    $exam = Exam::firstOrFail();
    expect($exam->duration_minutes)->toBe(100);

    $component->call('openEditModal', $exam->id)
        ->set('form.duration_minutes', 60)
        ->call('save')
        ->assertHasErrors(['form.duration_minutes']);
    expect($exam->fresh()->duration_minutes)->toBe(100);
});

test('service ujian menolak durasi selain 100 meskipun dipanggil tanpa form', function () {
    $service = app(ExamService::class);
    $data = [
        'title' => 'Ujian Langsung',
        'description' => null,
        'prodi_id' => $this->prodi->id,
        'duration_minutes' => 60,
        'passing_grade' => 75,
        'start_time' => now()->addDay(),
        'end_time' => now()->addDays(2),
    ];
    $rules = [['subject_id' => $this->subject->id, 'question_count' => 1]];

    expect(fn () => $service->createExam($data, $rules, auth()->user()))
        ->toThrow(InvalidArgumentException::class, 'Durasi ujian harus 100 menit.');

    $data['duration_minutes'] = 100;
    $exam = $service->createExam($data, $rules, auth()->user());
    expect($exam->duration_minutes)->toBe(100);

    $data['duration_minutes'] = 60;
    expect(fn () => $service->updateExam($exam, $data, $rules))
        ->toThrow(InvalidArgumentException::class, 'Durasi ujian harus 100 menit.');
    expect($exam->fresh()->duration_minutes)->toBe(100);
});
