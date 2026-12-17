<?php

use App\Models\User;
use App\Services\DatabaseBackupService;
use Illuminate\Database\Connection;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['Admin', 'Dosen', 'Mahasiswa'] as $name) {
        Role::create(['name' => $name]);
    }
});

test('hanya admin dapat melihat halaman dan menjalankan backup', function () {
    $admin = User::factory()->create(['identifier' => 'admin-backup']);
    $admin->assignRole('Admin');
    $dosen = User::factory()->create(['identifier' => 'dosen-backup']);
    $dosen->assignRole('Dosen');

    $this->get(route('admin.database-backup.index'))->assertRedirect();

    $this->actingAs($dosen)
        ->get(route('admin.database-backup.index'))->assertForbidden();
    $this->post(route('admin.database-backup.download'))->assertForbidden();

    $this->actingAs($admin)
        ->get(route('admin.database-backup.index'))
        ->assertOk()
        ->assertSee('Backup Database')
        ->assertSee('Buat dan Unduh ZIP');
});

test('admin mengunduh zip dari layanan backup', function () {
    $admin = User::factory()->create(['identifier' => 'admin-unduh-backup']);
    $admin->assignRole('Admin');

    $path = tempnam(sys_get_temp_dir(), 'corexa-test-zip-');
    $zip = new ZipArchive();
    expect($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE))->toBeTrue();
    $zip->addFromString('corexa-database.sql', 'CREATE TABLE test_backup (id INTEGER);');
    $zip->close();

    $service = Mockery::mock(DatabaseBackupService::class);
    $service->shouldReceive('create')->once()->andReturn([
        'path' => $path,
        'filename' => 'corexa-database-test.zip',
    ]);
    app()->instance(DatabaseBackupService::class, $service);

    try {
        $response = $this->actingAs($admin)->post(route('admin.database-backup.download'));
        $response->assertOk()->assertDownload('corexa-database-test.zip');
        expect($response->headers->get('Cache-Control'))->toContain('no-store');
    } finally {
        @unlink($path);
    }
});

test('layanan membuat zip berisi dump sql dan metadata tanpa menyisakan dump mentah', function () {
    $connection = Mockery::mock(Connection::class);
    $connection->shouldReceive('getDriverName')->andReturn('mysql');
    $connection->shouldReceive('getConfig')->andReturn(['username' => 'tester']);
    $connection->shouldReceive('getDatabaseName')->andReturn('corexa_test');

    $service = new class($connection) extends DatabaseBackupService {
        public ?string $sqlPath = null;

        public function __construct(private Connection $fakeConnection) {}

        protected function backupConnection(): Connection
        {
            return $this->fakeConnection;
        }

        protected function dumpMysql(array $config, string $database, string $sqlPath): void
        {
            expect($database)->toBe('corexa_test');
            $this->sqlPath = $sqlPath;
            file_put_contents($sqlPath, 'CREATE TABLE test_backup (id INTEGER);');
        }
    };

    $backup = $service->create();

    try {
        $zip = new ZipArchive();
        expect($zip->open($backup['path']))->toBeTrue()
            ->and($zip->getFromName('corexa-database.sql'))
            ->toBe('CREATE TABLE test_backup (id INTEGER);');
        $info = json_decode($zip->getFromName('backup-info.json'), true);
        expect($info['database_driver'])->toBe('mysql')
            ->and(file_exists($service->sqlPath))->toBeFalse();
        $zip->close();
    } finally {
        @unlink($backup['path']);
    }
});
