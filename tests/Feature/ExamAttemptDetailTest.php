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

test('monitor membuka detail dalam urutan attempt dan nilai cocok dengan penilaian', function () {
    $this->actingAs($this->teacher);
    $url = route('panel.exams.attempt-detail', ['exam' => $this->exam, 'attempt' => $this->attempt]);

    $this->get(route('panel.exams.monitor', $this->exam))
        ->assertOk()
        ->assertSee($url);

    $this->get($url)
        ->assertOk()
        ->assertSee($this->student->name)
        ->assertSee($this->student->identifier)
        ->assertSee($this->exam->title)
        ->assertSee('Nilai akhir')
        ->assertSee('33')
        ->assertSee('1 dari 3 soal')
        ->assertSee($this->lastSavedAt->format('d/m/Y H:i:s'))
        ->assertSeeInOrder(['Pertanyaan kosong', 'Pertanyaan salah', 'Pertanyaan benar'])
        ->assertSee('Kosong')
        ->assertSee('Pengecoh salah')
        ->assertSee('Kunci benar')
        ->assertSee('Benar')
        ->assertSee('Salah');

    expect($this->attempt->fresh()->score)->toBe(33);
});

test('admin dapat membuka detail, dosen lain dan peserta ditolak', function () {
    $url = route('panel.exams.attempt-detail', ['exam' => $this->exam, 'attempt' => $this->attempt]);

    $this->actingAs($this->admin)->get($url)->assertOk();
    $this->actingAs($this->otherTeacher)->get($url)->assertForbidden();
    $this->get(route('panel.exams.monitor', $this->exam))->assertForbidden();
    $this->actingAs($this->otherStudent)->get($url)->assertForbidden();
    $this->actingAs($this->student)->get($url)->assertForbidden();
});

test('attempt dari ujian lain tidak bisa dibuka lewat URL ujian ini', function () {
    $otherExam = $this->exam->replicate();
    $otherExam->title = 'Ujian Lain';
    $otherExam->save();

    $this->actingAs($this->admin)
        ->get(route('panel.exams.attempt-detail', ['exam' => $otherExam, 'attempt' => $this->attempt]))
        ->assertNotFound();
});

test('detail menjelaskan nilai nol akibat pelanggaran walau ada jawaban benar', function () {
    $attempt = ExamAttempt::create([
        'user_id' => $this->otherStudent->id,
        'exam_id' => $this->exam->id,
        'status' => 'in_progress',
        'started_at' => now(),
        'violation_count' => 2,
    ]);
    $question = $this->questions['benar'];
    DB::table('attempt_question')->insert([
        'exam_attempt_id' => $attempt->id,
        'question_id' => $question['question']->id,
        'order' => 1,
    ]);
    $this->actingAs($this->otherStudent);
    app(ExamAttemptService::class)->saveAnswer($attempt, $question['question']->id, $question['correct']->id);
    $this->actingAs($this->teacher);
    app(ExamAttemptService::class)->reviewViolation($attempt, 'failed', 'Terbukti membuka tab lain.');

    $this->actingAs($this->teacher)
        ->get(route('panel.exams.attempt-detail', ['exam' => $this->exam, 'attempt' => $attempt]))
        ->assertOk()
        ->assertSee('Nilai akhir')
        ->assertSee('1 dari 1 soal')
        ->assertSee('Nilai akhir 0 karena ujian diakhiri akibat pelanggaran');
    expect($attempt->fresh()->score)->toBe(0);
});

test('kunci ganda ditampilkan sebagai salah sesuai aturan skor', function () {
    $question = Question::create([
        'user_id' => $this->teacher->id,
        'prodi_id' => $this->student->prodi_id,
        'subject_id' => $this->questions['benar']['question']->subject_id,
        'question_text' => 'Pertanyaan kunci ganda',
        'question_format' => 'A',
    ]);
    $option = $question->options()->create(['option_text' => 'Kunci pertama', 'is_correct' => true]);
    $question->options()->create(['option_text' => 'Kunci kedua', 'is_correct' => true]);
    $attempt = ExamAttempt::create([
        'user_id' => $this->otherStudent->id,
        'exam_id' => $this->exam->id,
        'status' => 'in_progress',
        'started_at' => now(),
    ]);
    DB::table('attempt_question')->insert([
        'exam_attempt_id' => $attempt->id,
        'question_id' => $question->id,
        'order' => 1,
    ]);
    $this->actingAs($this->otherStudent);
    app(ExamAttemptService::class)->saveAnswer($attempt, $question->id, $option->id);
    app(ExamAttemptService::class)->submitAndCalculateScore($attempt);

    $this->actingAs($this->admin)
        ->get(route('panel.exams.attempt-detail', ['exam' => $this->exam, 'attempt' => $attempt]))
        ->assertOk()
        ->assertSee('Pertanyaan kunci ganda')
        ->assertSee('Salah (kunci tidak valid)')
        ->assertSee('Kunci tidak valid')
        ->assertSee('0 dari 1 soal');
    expect($attempt->fresh()->score)->toBe(0);
});
