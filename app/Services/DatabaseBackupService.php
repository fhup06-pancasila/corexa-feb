<?php

namespace App\Services;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\Process;
use ZipArchive;

class DatabaseBackupService
{
    /** @return array{path: string, filename: string} */
    public function create(): array
    {
        $connection = $this->backupConnection();
        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Backup ZIP saat ini hanya mendukung database MySQL atau MariaDB.');
        }

        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP ZIP belum tersedia pada server.');
        }

        $directory = storage_path('app/private/database-backups');
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('Direktori sementara backup tidak dapat dibuat.');
        }

        $sqlPath = tempnam($directory, 'corexa-sql-');
        $zipPath = tempnam($directory, 'corexa-zip-');
        if ($sqlPath === false || $zipPath === false) {
            if ($sqlPath !== false) @unlink($sqlPath);
            if ($zipPath !== false) @unlink($zipPath);
            throw new RuntimeException('Berkas sementara backup tidak dapat dibuat.');
        }

        @chmod($sqlPath, 0600);
        @chmod($zipPath, 0600);
        $completed = false;

        try {
            $this->dumpMysql($connection->getConfig(), $connection->getDatabaseName(), $sqlPath);

            if (! is_file($sqlPath) || filesize($sqlPath) === 0) {
                throw new RuntimeException('Dump database kosong.');
            }

            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Arsip ZIP tidak dapat dibuat.');
            }

            $zipReady = false;
            try {
                if (! $zip->addFile($sqlPath, 'corexa-database.sql')) {
                    throw new RuntimeException('Dump SQL tidak dapat dimasukkan ke ZIP.');
                }

                $manifest = json_encode([
                    'application' => 'COREXA',
                    'database_driver' => $connection->getDriverName(),
                    'created_at' => now()->toIso8601String(),
                    'format' => 'SQL dump in ZIP',
                ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
                if (! $zip->addFromString('backup-info.json', $manifest)) {
                    throw new RuntimeException('Informasi backup tidak dapat dimasukkan ke ZIP.');
                }
                $zipReady = true;
            } finally {
                if (! $zip->close()) {
                    $zipReady = false;
                }
            }

            if (! $zipReady) {
                throw new RuntimeException('Arsip ZIP tidak dapat diselesaikan.');
            }

            if (! is_file($zipPath) || filesize($zipPath) === 0) {
                throw new RuntimeException('Arsip backup kosong.');
            }

            $completed = true;

            return [
                'path' => $zipPath,
                'filename' => 'corexa-database-'.now()->format('Y-m-d_H-i-s').'.zip',
            ];
        } finally {
            @unlink($sqlPath);
            if (! $completed) @unlink($zipPath);
        }
    }

    protected function backupConnection(): Connection
    {
        return DB::connection();
    }

    /** @param array<string, mixed> $config */
    protected function dumpMysql(array $config, string $database, string $sqlPath): void
    {
        $command = [
            (string) config('backup.mysqldump_binary', 'mysqldump'),
            '--single-transaction',
            '--quick',
            '--routines',
            '--triggers',
            '--events',
            '--hex-blob',
            '--no-tablespaces',
            '--default-character-set=utf8mb4',
            '--result-file='.$sqlPath,
            '--user='.(string) ($config['username'] ?? ''),
        ];

        if (! empty($config['unix_socket'])) {
            $command[] = '--socket='.(string) $config['unix_socket'];
        } else {
            $command[] = '--host='.(string) ($config['host'] ?? '127.0.0.1');
            $command[] = '--port='.(string) ($config['port'] ?? '3306');
        }

        $command[] = '--databases';
        $command[] = $database;

        // The password stays out of the command line and process error output.
        $process = new Process($command, null, ['MYSQL_PWD' => (string) ($config['password'] ?? '')]);
        $process->setTimeout(max(30, (int) config('backup.timeout_seconds', 600)));
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException('mysqldump gagal. Periksa akses database, lokasi binary, dan log server.');
        }
    }
}
