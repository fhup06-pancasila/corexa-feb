<?php

use App\Models\Exam;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Support\Facades\DB;

/*
 * Memastikan sesi login tidak berakhir selama ujian 100 menit berlangsung.
 * Sesi Laravel berakhir bila tidak ada permintaan selama `session.lifetime` menit (idle),
 * jadi yang menjaga sesi adalah permintaan berkala dari halaman ujian:
 * - sebelum ujian dimulai: heartbeat tiap 5 menit (take-exam & daftar ujian),
 * - selama ujian: syncTime tiap 15 detik.
 */

function examPageSource(): string
{
    return file_get_contents(resource_path('views/livewire/pages/mahasiswa/take-exam.blade.php'));
}

function lifetimeFromEnvFile(): int
{
    preg_match('/^SESSION_LIFETIME=(\d+)/m', file_get_contents(base_path('.env.example')), $m);

    return (int) ($m[1] ?? 0);
}

test('batas sesi lebih panjang dari durasi ujian dan semua interval heartbeat', function () {
    $lifetimeSeconds = lifetimeFromEnvFile() * 60;
    $source = examPageSource();

    preg_match('/this\.syncInterval = setInterval\(\(\) => this\.syncTime\(\), (\d+)\)/', $source, $sync);
    preg_match('/\$wire\.heartbeat\(\)\.catch\(\(\) => \{\}\);\s*\}, (\d+)\)/', $source, $heartbeat);
    $listSource = file_get_contents(resource_path('views/livewire/pages/mahasiswa/exam-list.blade.php'));

    expect(Exam::DURATION_MINUTES)->toBe(100)
        ->and(lifetimeFromEnvFile())->toBeGreaterThan(Exam::DURATION_MINUTES)
        ->and($sync[1] ?? null)->not->toBeNull('sinkronisasi waktu ujian tidak ditemukan')
        ->and((int) $sync[1] / 1000)->toBeLessThan($lifetimeSeconds)
        ->and($heartbeat[1] ?? null)->not->toBeNull('heartbeat sebelum ujian tidak ditemukan')
        ->and((int) $heartbeat[1] / 1000)->toBeLessThan($lifetimeSeconds)
        ->and($listSource)->toContain('wire:poll.300s.keep-alive="heartbeat"');
});

test('sesi tetap aktif dari login, menunggu, sampai ujian 100 menit selesai', function () {
    $lifetime = lifetimeFromEnvFile();
    $handler = new DatabaseSessionHandler(DB::connection(), 'sessions', $lifetime, app());
    $id = str_repeat('a', 40);
    $payload = base64_encode(serialize(['login_web_x' => 1]));

    $this->travelTo(now()->startOfMinute());
    $handler->write($id, $payload); // login

    // Menunggu 90 menit di halaman instruksi: heartbeat tiap 5 menit.
    for ($minute = 5; $minute <= 90; $minute += 5) {
        $this->travel(5)->minutes();
        expect($handler->read($id))->toBe($payload);
        $handler->write($id, $payload);
    }

    // Ujian 100 menit: syncTime tiap 15 detik.
    for ($second = 15; $second <= Exam::DURATION_MINUTES * 60; $second += 15) {
        $this->travel(15)->seconds();
        expect($handler->read($id))->toBe($payload, "sesi hilang pada detik ke-{$second} ujian");
        $handler->write($id, $payload);
    }

    // Halaman hasil ujian setelah waktu habis masih dalam sesi yang sama.
    $this->travel(1)->minutes();
    expect($handler->read($id))->toBe($payload);
});

test('tanpa permintaan apa pun lebih lama dari batas sesi, sesi memang berakhir', function () {
    $lifetime = lifetimeFromEnvFile();
    $handler = new DatabaseSessionHandler(DB::connection(), 'sessions', $lifetime, app());
    $id = str_repeat('b', 40);
    $payload = base64_encode(serialize(['login_web_x' => 1]));

    $this->travelTo(now()->startOfMinute());
    $handler->write($id, $payload);

    // Laptop tertidur selama durasi ujian penuh: sesi masih aman.
    $this->travel(Exam::DURATION_MINUTES)->minutes();
    expect($handler->read($id))->toBe($payload);

    $this->travel($lifetime)->minutes();
    expect($handler->read($id))->toBe('');
});
