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
    foreach (['Admin', 'Dosen', 'Mahasiswa'] as $role) Role::create(['name' => $role]);

    $prodi = Prodi::create(['name' => 'Teknik Sipil']);
    $subject = Subject::create(['name' => 'Konstruksi', 'code' => 'KON']);
    $this->teacher = User::factory()->create(['identifier' => 'dosen-detail', 'prodi_id' => $prodi->id]);
    $this->otherTeacher = User::factory()->create(['identifier' => 'dosen-lain-detail', 'prodi_id' => $prodi->id]);
    $this->admin = User::factory()->create(['identifier' => 'admin-detail', 'prodi_id' => $prodi->id]);
    $this->student = User::factory()->create(['identifier' => 'mahasiswa-detail', 'prodi_id' => $prodi->id]);
    $this->otherStudent = User::factory()->create(['identifier' => 'mahasiswa-lain-detail', 'prodi_id' => $prodi->id]);
    $this->teacher->assignRole('Dosen');
    $this->otherTeacher->assignRole('Dosen');
    $this->admin->assignRole('Admin');
    $this->student->assignRole('Mahasiswa');
    $this->otherStudent->assignRole('Mahasiswa');

    $this->exam = Exam::create([
        'user_id' => $this->teacher->id,
        'prodi_id' => $prodi->id,
        'title' => 'Ujian Detail Jawaban',
        'duration_minutes' => 30,
        'passing_grade' => 75,
        'start_time' => now()->subDay(),
        'end_time' => now()->addDay(),
    ]);
    $this->exam->rules()->create(['subject_id' => $subject->id, 'question_count' => 3]);

    foreach (['benar', 'salah', 'kosong'] as $kind) {
        $question = Question::create([
            'user_id' => $this->teacher->id,
            'prodi_id' => $prodi->id,
            'subject_id' => $subject->id,
            'question_text' => "Pertanyaan {$kind}",
            'question_format' => 'A',
        ]);
        $correct = $question->options()->create(['option_text' => "Kunci {$kind}", 'is_correct' => true]);
        $wrong = $question->options()->create(['option_text' => "Pengecoh {$kind}", 'is_correct' => false]);
        $this->questions[$kind] = compact('question', 'correct', 'wrong');
    }

    $this->attempt = ExamAttempt::create([
        'user_id' => $this->student->id,
        'exam_id' => $this->exam->id,
        'status' => 'in_progress',
        'started_at' => now(),
    ]);
    foreach (['kosong', 'salah', 'benar'] as $index => $kind) {
        DB::table('attempt_question')->insert([
            'exam_attempt_id' => $this->attempt->id,
            'question_id' => $this->questions[$kind]['question']->id,
            'order' => $index + 1,
        ]);
    }

    $this->actingAs($this->student);
    $service = app(ExamAttemptService::class);
    $service->saveAnswer($this->attempt, $this->questions['benar']['question']->id, $this->questions['benar']['correct']->id);
    $this->travel(5)->seconds();
    $service->saveAnswer($this->attempt, $this->questions['salah']['question']->id, $this->questions['salah']['wrong']->id);
    $this->lastSavedAt = $this->attempt->answers()->where('question_id', $this->questions['salah']['question']->id)->first()->updated_at;
    $service->submitAndCalculateScore($this->attempt);
});

test('admin melihat seluruh soal, jawaban mahasiswa, skor, dan kunci jawaban terpisah', function () {
    $this->actingAs($this->admin);

    $this->get(route('admin.exam-results.index'))
        ->assertOk()
        ->assertSee($this->student->name)
        ->assertSee('Ujian Detail Jawaban')
        ->assertSee(route('admin.exam-results.show', $this->attempt));

    $response = $this->get(route('admin.exam-results.show', $this->attempt))->assertOk();
    $this->attempt->refresh();

    $response->assertSee('Skor akhir')
        ->assertSee((string) $this->attempt->score)
        ->assertSee('Jawaban Mahasiswa')
        ->assertSee('Kunci Jawaban Sistem')
        ->assertSee('Pertanyaan benar')
        ->assertSee('Pertanyaan salah')
        ->assertSee('Pertanyaan kosong')
        ->assertSee('Tidak dijawab')
        ->assertSee('Pengecoh salah')
        ->assertSee('Kunci salah');

    $html = $response->getContent();
    $answersTab = substr($html, strpos($html, 'data-section="answers"'), strpos($html, 'data-section="key"') - strpos($html, 'data-section="answers"'));
    $keyTab = substr($html, strpos($html, 'data-section="key"'), strpos($html, 'data-section="compare"') - strpos($html, 'data-section="key"'));
    expect($answersTab)->toContain('Dipilih mahasiswa')->not->toContain('>Kunci jawaban<');
    expect($keyTab)->toContain('Kunci jawaban')->not->toContain('Dipilih mahasiswa');
});

test('halaman hasil ujian admin menampilkan jawaban dan kunci pada bagian terpisah', function () {
    $this->actingAs($this->admin);
    $this->attempt->refresh();

    Volt::test('pages.admin.exam-results')
        ->assertSee($this->student->name)
        ->assertSee('Ujian Detail Jawaban');

    $component = Volt::test('pages.admin.exam-result-detail', ['attempt' => $this->attempt])
        ->assertSee('Skor akhir')
        ->assertSee('Jawaban Mahasiswa')
        ->assertSee('Kunci Jawaban Sistem')
        ->assertSee('Pertanyaan kosong')
        ->assertSee('Tidak dijawab');

    $rows = $component->viewData('rows')->keyBy('question');
    expect($rows['Pertanyaan benar']['status'])->toBe('correct')
        ->and($rows['Pertanyaan salah']['status'])->toBe('wrong')
        ->and($rows['Pertanyaan salah']['selected']['text'])->toBe('Pengecoh salah')
        ->and($rows['Pertanyaan salah']['correct']->pluck('text')->all())->toBe(['Kunci salah'])
        ->and($rows['Pertanyaan kosong']['status'])->toBe('empty')
        ->and($rows->pluck('number')->all())->toBe([1, 2, 3]);
    expect($component->viewData('summary'))->toMatchArray(['total' => 3, 'correct' => 1, 'wrong' => 1, 'empty' => 1]);
    expect($this->attempt->score)->toBe(33);
});

test('hanya admin yang dapat membuka hasil ujian mahasiswa', function () {
    foreach ([$this->teacher, $this->student] as $user) {
        $this->actingAs($user);
        $this->get(route('admin.exam-results.index'))->assertForbidden();
        $this->get(route('admin.exam-results.show', $this->attempt))->assertForbidden();
    }
});

test('tab rincian perhitungan menampilkan rumus skor sesuai jumlah benar dan total soal', function () {
    $this->actingAs($this->admin);
    $this->attempt->refresh();

    $component = Volt::test('pages.admin.exam-result-detail', ['attempt' => $this->attempt])
        ->assertSee('Rincian Perhitungan')
        ->assertSee('skor = 1 &divide; 3 &times; 100 = 33', false)
        ->assertSee('Skor hasil perhitungan sama dengan skor tersimpan.');

    $calc = $component->viewData('calculation');
    expect($calc['rounded'])->toBe(33)
        ->and($calc['capped'])->toBe(33)
        ->and((int) $this->attempt->score)->toBe($calc['capped']);
});

test('rincian perhitungan memberi peringatan jika skor tersimpan berbeda dari hasil hitung ulang', function () {
    $this->actingAs($this->admin);
    $this->attempt->forceFill(['score' => 80])->save();

    Volt::test('pages.admin.exam-result-detail', ['attempt' => $this->attempt->fresh()])
        ->assertSee('berbeda dengan skor tersimpan (80)');
});

test('data lama tanpa alasan penutupan dengan 2 pelanggaran dikenali sebagai skor 0 karena pelanggaran', function () {
    $this->actingAs($this->admin);
    $this->attempt->forceFill(['score' => 0, 'status' => 'failed', 'closure_reason' => null, 'violation_count' => 2])->save();

    Volt::test('pages.admin.exam-result-detail', ['attempt' => $this->attempt->fresh()])
        ->assertSee('Skor tersimpan 0 karena ujian diakhiri akibat pelanggaran')
        ->assertDontSee('berbeda dengan skor tersimpan');
});
