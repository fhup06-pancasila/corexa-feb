<?php

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamAttemptEvent;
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
    $prodi = Prodi::create(['name' => 'Teknik Sipil']);
    $subject = Subject::create(['name' => 'Mekanika', 'code' => 'MK']);
    $this->teacher = User::factory()->create(['prodi_id' => $prodi->id]);
    $this->student = User::factory()->create(['prodi_id' => $prodi->id]);
    $this->actingAs($this->student);
    $this->exam = Exam::create([
        'user_id' => $this->teacher->id, 'prodi_id' => $prodi->id, 'title' => 'Ujian Revisi',
        'duration_minutes' => 100, 'passing_grade' => 75,
        'start_time' => now()->subDay(), 'end_time' => now()->addDay(),
    ]);
    $this->exam->rules()->create(['subject_id' => $subject->id, 'question_count' => 1]);
    $this->question = Question::create([
        'user_id' => $this->teacher->id, 'prodi_id' => $prodi->id, 'subject_id' => $subject->id,
        'question_text' => 'Soal lima opsi', 'question_format' => 'A',
    ]);
    foreach (range(1, 5) as $number) {
        $this->question->options()->create(['option_text' => "Opsi {$number}", 'is_correct' => $number === 3]);
    }
    $this->correct = $this->question->options()->where('is_correct', true)->value('id');
    $this->wrong = $this->question->options()->where('is_correct', false)->value('id');
    $this->service = app(ExamAttemptService::class);
    $this->attempt = $this->service->beginAttempt($this->service->startAttempt($this->exam, $this->student));
    $this->closure = fn () => $this->attempt->events()
        ->whereIn('event_type', [ExamAttemptEvent::SUBMITTED, ExamAttemptEvent::TIMEOUT, ExamAttemptEvent::VIOLATION])
        ->sole();
});

test('permintaan lama yang tiba terakhir tidak menimpa jawaban baru', function () {
    $now = now()->getTimestampMs();
    $this->service->saveAnswer($this->attempt, $this->question->id, $this->correct, $now - 1000);
    $answer = $this->service->saveAnswer($this->attempt, $this->question->id, $this->wrong, $now - 5000);

    expect($answer->question_option_id)->toBe($this->correct)
        ->and($this->attempt->answers()->sole()->question_option_id)->toBe($this->correct)
        ->and($this->attempt->events()->where('event_type', ExamAttemptEvent::ANSWER_STALE)->sole()->metadata['ignored_option_id'])->toBe($this->wrong)
        ->and($this->service->submitAndCalculateScore($this->attempt)->score)->toBe(100);
});

test('jam perangkat yang terlalu cepat tidak mengunci jawaban berikutnya', function () {
    $this->service->saveAnswer($this->attempt, $this->question->id, $this->wrong, now()->addYear()->getTimestampMs());
    $this->travel(1)->second();
    $answer = $this->service->saveAnswer($this->attempt, $this->question->id, $this->correct, now()->getTimestampMs());

    expect($answer->question_option_id)->toBe($this->correct);
});

test('memilih kembali opsi yang sama tetap memajukan revisi', function () {
    $now = now()->getTimestampMs();
    $this->service->saveAnswer($this->attempt, $this->question->id, $this->correct, $now - 3000);
    $this->service->saveAnswer($this->attempt, $this->question->id, $this->correct, $now - 1000);
    $this->service->saveAnswer($this->attempt, $this->question->id, $this->wrong, $now - 2000);

    expect($this->attempt->answers()->sole()->question_option_id)->toBe($this->correct);
});

test('jawaban tanpa revisi dari sebelum pembaruan tetap dapat diubah', function () {
    $this->service->saveAnswer($this->attempt, $this->question->id, $this->wrong);
    DB::table('student_answers')->update(['client_revision' => null]);

    expect($this->service->saveAnswer($this->attempt, $this->question->id, $this->correct, 1)->question_option_id)->toBe($this->correct);
});

test('waktu habis menyimpan bukti penutupan dan jawaban tertunda tanpa menilainya', function () {
    $this->service->saveAnswer($this->attempt, $this->question->id, $this->wrong);
    $this->travel(100)->minutes();

    Volt::test('pages.mahasiswa.take-exam', ['exam' => $this->exam]);
    expect($this->attempt->fresh()->score)->toBe(0);
    $first = ($this->closure)()->metadata;
    expect($first['pending_count'])->toBe(0)
        ->and($first['answered_count'])->toBe(1)
        ->and($first['question_count'])->toBe(1)
        ->and($first['decided_by'])->toBe('sistem')
        ->and($first['deadline'])->not->toBeNull()
        ->and(($this->closure)()->actor_id)->toBe($this->student->id);
});

test('daftar tertunda disaring ke soal milik attempt dan tampil di halaman hasil', function () {
    $this->travel(100)->minutes();
    $this->service->finishExpiredAttempt($this->attempt, [
        ['question_id' => $this->question->id, 'option_id' => $this->correct, 'revision' => 5],
        ['question_id' => $this->question->id, 'option_id' => $this->wrong],
        ['question_id' => 999999, 'option_id' => 1],
        'bukan data',
    ]);

    expect(($this->closure)()->metadata['pending_answers'])->toEqual([
        ['question_id' => $this->question->id, 'option_id' => $this->correct, 'revision' => 5],
    ])->and($this->attempt->fresh()->score)->toBe(0)
        ->and($this->attempt->answers()->count())->toBe(0);

    Volt::test('pages.mahasiswa.exam-result', ['attempt' => $this->attempt->fresh()])
        ->assertSee('1 jawaban belum diterima server');
});

test('halaman ujian memberi konfirmasi berisi jawaban yang berlaku', function () {
    $now = now()->getTimestampMs();
    $page = Volt::test('pages.mahasiswa.take-exam', ['exam' => $this->exam]);
    $page->call('saveAnswer', $this->question->id, $this->correct, $now - 1000)
        ->assertReturned(fn ($ack) => $ack['accepted'] === true && $ack['revision'] === $now - 1000);
    $page->call('saveAnswer', $this->question->id, $this->wrong, $now - 2000)
        ->assertReturned(fn ($ack) => $ack['accepted'] === false && $ack['option_id'] === $this->correct);
});

test('nilai mengikuti ID opsi pada semua posisi label A sampai E', function () {
    $positions = [];
    for ($i = 0; $i < 200 && count($positions) < 5; $i++) {
        $student = User::factory()->create(['prodi_id' => $this->exam->prodi_id]);
        $this->actingAs($student);
        $attempt = $this->service->beginAttempt($this->service->startAttempt($this->exam, $student));
        $position = $this->service->orderedOptions($attempt, $this->question->fresh())->search(fn ($o) => $o->id === $this->correct);
        $this->service->saveAnswer($attempt, $this->question->id, $this->correct);
        expect($this->service->submitAndCalculateScore($attempt)->score)->toBe(100);
        $positions[$position] = true;
    }

    expect($positions)->toHaveCount(5);
});

test('ID permintaan sama pada header dan riwayat, dan tidak dapat ditentukan klien', function () {
    Role::findOrCreate('Mahasiswa');
    $this->student->assignRole('Mahasiswa');
    $response = $this->withHeader('X-Request-Id', 'palsu')->get(route('mahasiswa.exams.take', $this->exam))->assertOk();
    $requestId = $response->headers->get('X-Request-Id');

    expect($requestId)->toMatch('/^[0-9a-f-]{36}$/')
        ->and($this->attempt->events()->where('event_type', ExamAttemptEvent::RESUMED)->latest('id')->first()->request_id)->toBe($requestId);
});

test('pengelola melihat bukti penutupan dan peringatan kunci lama, mahasiswa tidak dapat membuka panduan', function () {
    Role::findOrCreate('Admin');
    Role::findOrCreate('Dosen');
    Role::findOrCreate('Mahasiswa');
    $this->student->assignRole('Mahasiswa');
    $this->get(route('panel.guide'))->assertForbidden();

    $this->service->submitAndCalculateScore($this->attempt);
    DB::table('attempt_question')->update(['key_valid' => null, 'correct_option_id' => null]);
    $this->actingAs($this->teacher->assignRole('Admin'));

    $this->get(route('panel.guide'))->assertOk()->assertSee('Penanganan kendala');
    $this->get(route('panel.exams.attempt-detail', [$this->exam, $this->attempt]))
        ->assertOk()->assertSee('jawaban diterima server 0 dari 1 soal')->assertSee('tidak menyimpan salinan kunci');
    $this->get(route('admin.exam-results.show', $this->attempt))->assertOk()->assertSee('tidak menyimpan salinan kunci');
});

test('audit data menemukan attempt ganda tanpa mengubah data', function () {
    $this->artisan('exam:audit-integrity')->assertSuccessful();
    ExamAttempt::create(['user_id' => $this->student->id, 'exam_id' => $this->exam->id, 'status' => 'in_progress']);
    $this->artisan('exam:audit-integrity')->assertFailed();
    expect(ExamAttempt::count())->toBe(2);
});

test('state awal halaman tidak berubah setelah jawaban tersimpan sehingga timer tidak dibuat ulang', function () {
    $xData = fn (string $html) => Illuminate\Support\Str::between($html, 'x-data="{', 'timerInterval:');
    $answers = fn (string $html) => Illuminate\Support\Str::between($html, 'selectedAnswers:', 'pendingAnswers:');
    $page = Volt::test('pages.mahasiswa.take-exam', ['exam' => $this->exam]);
    $before = $page->html();
    $this->travel(30)->seconds();
    $page->call('saveAnswer', $this->question->id, $this->correct)->call('syncTime');

    expect($xData($page->html()))->toBe($xData($before))
        ->and($answers($page->html()))->toBe($answers($before))
        ->and($before)->toContain('deadlineMs');
});
