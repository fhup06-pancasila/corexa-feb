<?php

namespace App\Services;

use App\Imports\StudentsImport;
use App\Models\User;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;

class UserService
{
    /**
     * Membuat pengguna baru beserta perannya dalam satu transaksi database.
     *
     * @param array $data Data pengguna (name, identifier, password, prodi_id)
     * @param string $roleName Nama peran yang akan diberikan
     * @return User
     * @throws \Exception
     */
    public function createUser(array $data, string $roleName): User
    {
        // Pastikan peran yang diminta ada di database
        if (!Role::where('name', $roleName)->exists()) {
            throw new InvalidArgumentException("Peran '{$roleName}' tidak ditemukan.");
        }

        // Gunakan transaction untuk memastikan data konsisten
        return DB::transaction(function () use ($data, $roleName) {
            $user = User::create([
                'name' => $data['name'],
                'identifier' => $data['identifier'],
                'password' => Hash::make($data['password'] ?? 'password'), // Default password 'password'
                'prodi_id' => $data['prodi_id'] ?? null,
                'email' => $data['email'] ?? null,
            ]);

            $user->assignRole($roleName);

            return $user;
        });
    }

    /**
     * Mengimpor data mahasiswa dari file Excel.
     *
     * @param UploadedFile $file File Excel yang diunggah
     * @param bool $dryRun Periksa file tanpa membuat akun
     * @return array Hasil impor (berhasil, gagal, pesan error)
     */
    public function importStudents(UploadedFile $file, bool $dryRun = false): array
    {
        $import = new StudentsImport($this, $dryRun);

        try {

            // Menjalankan proses impor
            Excel::import($import, $file);

            if ($import->getImportedCount() === 0 && $import->getFailedCount() === 0) {
                return [
                    'success' => false,
                    'success_count' => 0,
                    'failed_count' => 1,
                    'errors' => ['File tidak berisi baris mahasiswa untuk diimpor.'],
                ];
            }

            // Mengembalikan hasil rekapitulasi dari kelas import
            return [
                'success' => true,
                'success_count' => $import->getImportedCount(),
                'failed_count' => $import->getFailedCount(),
                'errors' => $import->getErrors(),
            ];
        } catch (Exception $e) {
            // Impor dapat berhenti setelah beberapa baris berhasil disimpan.
            return [
                'success' => false,
                'success_count' => $import->getImportedCount(),
                'failed_count' => $import->getFailedCount() + 1,
                'errors' => [...$import->getErrors(), 'File tidak dapat diproses: ' . $e->getMessage()],
            ];
        }
    }
}

