<?php

use App\Models\Certificate;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamAttemptEvent;
use App\Models\Prodi;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Services\ExamAttemptService;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->travelTo(now()->startOfSecond());
    foreach (['Admin', 'Dosen', 'Mahasiswa'] as $role) {
        Role::create(['name' => $role]);
    }
    $prodi = Prodi::create(['name' => 'Hukum']);
    $subject = Subject::create(['name' => 'Perdata', 'code' => 'PD']);
    $this->teacher = User::factory()->create(['prodi_id' => $prodi->id])->assignRole('Dosen');
    $this->student = User::factory()->create(['prodi_id' => $prodi->id])->assignRole('Mahasiswa');
    $this->actingAs($this->student);
    $this->exam = Exam::create([
        'user_id' => $this->teacher->id, 'prodi_id' => $prodi->id, 'title' => 'Ujian Tinjauan',
        'duration_minutes' => 100, 'passing_grade' => 75,
        'start_time' => now()->subDay(), 'end_time' => now()->addDay(),
    ]);
    $this->exam->rules()->create(['subject_id' => $subject->id, 'question_count' => 1]);
    $question = Question::create([
        'user_id' => $this->teacher->id, 'prodi_id' => $prodi->id, 'subject_id' => $subject->id,
        'question_text' => 'Soal tinjauan', 'question_format' => 'A',
    ]);
    $correct = $question->options()->create(['option_text' => 'Benar', 'is_correct' => true]);
    $question->options()->create(['option_text' => 'Salah', 'is_correct' => false]);
    $this->service = app(ExamAttemptService::class);
    $this->attempt = $this->service->beginAttempt($this->service->startAttempt($this->exam, $this->student));
    $this->service->saveAnswer($this->attempt, $question->id, $correct->id);
    $this->violate = function (int $times) {
        foreach (range(1, $times) as $number) {
            $this->travel(5)->seconds();
            $this->service->recordViolation($this->attempt, 'tab_hidden', "kejadian-{$number}-".uniqid());
        }
    };
    $this->reviews = fn () => $this->attempt->events()->where('event_type', ExamAttemptEvent::VIOLATION_REVIEWED)->get();
});

test('berapa pun pelanggaran, ujian tetap berjalan dan nilai dihitung normal', function () {
    ($this->violate)(6);
    expect($this->attempt->fresh()->status)->toBe('in_progress')
        ->and($this->attempt->fresh()->violation_count)->toBe(6);

    Volt::test('pages.mahasiswa.take-exam', ['exam' => $this->exam])
        ->call('violationOccurred', 'fullscreen_exit', 'kejadian-halaman')
        ->assertNoRedirect();
    expect($this->service->submitAndCalculateScore($this->attempt)->score)->toBe(100);
});

test('pengawas mengakhiri ujian berjalan dengan nilai 0 dan keputusannya tercatat', function () {
    ($this->violate)(1);
    $this->actingAs($this->teacher);
    Volt::test('pages.dosen.exam-attempt-detail', ['exam' => $this->exam, 'attempt' => $this->attempt])
        ->set('reviewNote', 'pendek')->call('reviewViolation', 'failed')->assertHasErrors('reviewNote')
        ->set('reviewNote', 'Terbukti membuka catatan di tab lain.')->call('reviewViolation', 'failed')
        ->assertHasNoErrors()->assertSee('Keputusan pengawas atas pelanggaran')->assertDontSee('Akhiri ujian dengan nilai 0');

    $fresh = $this->attempt->fresh();
    $event = ($this->reviews)()->sole();
    expect($fresh->score)->toBe(0)
        ->and($fresh->closure_reason)->toBe(ExamAttempt::REASON_VIOLATION)
        ->and($event->actor_id)->toBe($this->teacher->id)
        ->and($event->metadata['before']['status'])->toBe('in_progress')
        ->and($event->metadata['note'])->toBe('Terbukti membuka catatan di tab lain.');
    expect(fn () => $this->service->reviewViolation($fresh, 'cleared', 'Keputusan kedua ditolak.'))->toThrow(HttpException::class);
});

test('nilai 0 sesudah ujian selesai menyimpan nilai lama dan mencabut sertifikat', function () {
    ($this->violate)(2);
    $this->service->submitAndCalculateScore($this->attempt);
    $submittedAt = $this->attempt->fresh()->submitted_at;
    Certificate::create(['user_id' => $this->student->id, 'exam_attempt_id' => $this->attempt->id, 'certificate_code' => 'CERT-UJI', 'issued_at' => now()]);

    $this->travel(1)->day();
    $this->actingAs($this->teacher);
    $this->service->reviewViolation($this->attempt, 'failed', 'Terbukti setelah pemeriksaan.');
    $metadata = ($this->reviews)()->sole()->metadata;

    expect($this->attempt->fresh()->score)->toBe(0)
        ->and($this->attempt->fresh()->status)->toBe('failed')
        ->and($this->attempt->fresh()->submitted_at->equalTo($submittedAt))->toBeTrue()
        ->and($metadata['before']['score'])->toBe(100)
        ->and($metadata['revoked_certificate_code'])->toBe('CERT-UJI')
        ->and(Certificate::count())->toBe(0);
});

test('keputusan pada ujian yang tenggatnya baru lewat tetap menjadi nilai 0', function () {
    ($this->violate)(1);
    $this->travel(101)->minutes();
    $this->actingAs($this->teacher);
    expect($this->service->reviewViolation($this->attempt, 'failed', 'Terbukti membuka tab lain.')->closure_reason)
        ->toBe(ExamAttempt::REASON_VIOLATION)
        ->and($this->attempt->fresh()->score)->toBe(0);
});

test('tanpa sanksi tidak mengubah nilai, dan pelanggaran baru meminta tinjauan lagi', function () {
    $monitor = fn () => Volt::test('pages.dosen.exam-monitor', ['exam' => $this->exam]);
    $this->actingAs($this->teacher);
    $monitor()->assertDontSee('Perlu ditinjau');

    $this->actingAs($this->student);
    ($this->violate)(1);
    $this->actingAs($this->teacher);
    $monitor()->assertSee('Perlu ditinjau');
    $this->service->reviewViolation($this->attempt, 'cleared', 'Notifikasi sistem, bukan kecurangan.');
    $monitor()->assertDontSee('Perlu ditinjau');
    expect($this->attempt->fresh()->status)->toBe('in_progress');

    $this->actingAs($this->student);
    ($this->violate)(1);
    $this->actingAs($this->teacher);
    $monitor()->assertSee('Perlu ditinjau');
});

test('peserta dan dosen lain tidak dapat memutuskan, dan harus ada pelanggaran', function () {
    $decide = fn () => $this->service->reviewViolation($this->attempt, 'failed', 'Alasan yang cukup panjang.');
    $this->actingAs($this->teacher);
    expect($decide)->toThrow(HttpException::class, 'Tidak ada pelanggaran yang tercatat.');

    $this->actingAs($this->student);
    ($this->violate)(1);
    expect($decide)->toThrow(HttpException::class);
    $this->actingAs(User::factory()->create()->assignRole('Dosen'));
    expect($decide)->toThrow(HttpException::class);
    expect($this->attempt->fresh()->status)->toBe('in_progress')->and(($this->reviews)())->toHaveCount(0);

    $this->actingAs(User::factory()->create()->assignRole('Admin'));
    expect($decide()->score)->toBe(0);
});
