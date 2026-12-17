<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DatabaseBackupService;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class DatabaseBackupController extends Controller
{
    public function download(DatabaseBackupService $backupService): BinaryFileResponse|\Illuminate\Http\RedirectResponse
    {
        try {
            $backup = $backupService->create();
        } catch (Throwable $exception) {
            Log::error('Backup database gagal', [
                'admin_id' => auth()->id(),
                'exception' => $exception,
            ]);

            return back()->with('backup_error', 'Backup gagal dibuat. Periksa konfigurasi mysqldump dan log server.');
        }

        Log::info('Backup database dibuat oleh admin', [
            'admin_id' => auth()->id(),
            'filename' => $backup['filename'],
        ]);

        return response()->download($backup['path'], $backup['filename'], [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
        ])->deleteFileAfterSend(true);
    }
}
