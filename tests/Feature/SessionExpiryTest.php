<?php

use App\Models\Exam;
use App\Models\Prodi;
use App\Models\User;

beforeEach(function () {
    $prodi = Prodi::create(['name' => 'Sistem Informasi']);
    $teacher = User::factory()->create(['identifier' => 'dosen-sesi', 'prodi_id' => $prodi->id]);
    $this->exam = Exam::create([
        'user_id' => $teacher->id,
        'prodi_id' => $prodi->id,
        'title' => 'Ujian Sesi Berakhir',
        'duration_minutes' => 30,
        'passing_grade' => 75,
        'start_time' => now()->subDay(),
        'end_time' => now()->addDay(),
    ]);
});

test('permintaan Livewire tanpa sesi login dibalas 401, bukan redirect ke login', function () {
    $this->withHeaders(['X-Livewire' => ''])
        ->get(route('mahasiswa.exams.take', $this->exam))
        ->assertStatus(401)
        ->assertJson(['message' => 'Sesi login Anda telah berakhir.']);
});

test('membuka halaman ujian tanpa sesi tetap diarahkan ke login dan mengingat halaman ujian', function () {
    $url = route('mahasiswa.exams.take', $this->exam);

    $this->get($url)->assertRedirect(route('login'));

    expect(session('url.intended'))->toBe($url);
});
