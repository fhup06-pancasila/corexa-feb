<?php

namespace App\Imports;

use App\Models\Prodi;
use App\Services\UserService;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class StudentsImport implements ToCollection, WithHeadingRow, WithMultipleSheets
{
    protected UserService $userService;
    private int $importedCount = 0;
    private array $errors = [];
    private array $seenIdentifiers = [];

    /**
     * Menyuntikkan UserService agar bisa memanggil method createUser.
     */
    public function __construct(UserService $userService, private readonly bool $dryRun = false)
    {
        $this->userService = $userService;
    }

    public function sheets(): array
    {
        // Sheet kedua pada template resmi hanya berisi petunjuk pengisian.
        return [0 => $this];
    }

    /**
     * Method ini akan dieksekusi untuk setiap baris di dalam file Excel.
     *
     * @param Collection $rows
     */
    public function collection(Collection $rows): void
    {
        foreach ($rows as $rowIndex => $row) {
            if (collect($row)->every(fn ($value) => trim((string) $value) === '')) {
                continue; // Baris kosong dilewati, sama seperti impor soal.
            }

            try {
                $data = [
                    'nama_mahasiswa' => trim((string) ($row['nama_mahasiswa'] ?? '')),
                    'npm' => trim((string) ($row['npm'] ?? '')),
                    'prodi_nama' => trim((string) ($row['prodi_nama'] ?? '')),
                    'email' => trim((string) ($row['email'] ?? '')),
                    'password' => (string) ($row['password'] ?? ''),
                ];

                $validator = Validator::make($data, $this->rules(), $this->customValidationMessages());
                if ($validator->fails()) {
                    throw new \InvalidArgumentException(implode(' ', $validator->errors()->all()));
                }

                $prodi = Prodi::whereRaw('LOWER(name) = ?', [mb_strtolower($data['prodi_nama'])])->first();

                if (!$prodi) {
                    throw new \InvalidArgumentException("Prodi '{$data['prodi_nama']}' tidak ditemukan di database.");
                }

                // Saat pemeriksaan, baris sebelumnya belum tersimpan sehingga aturan unik tidak menangkapnya.
                $identifier = mb_strtolower($data['npm']);
                if (isset($this->seenIdentifiers[$identifier])) {
                    throw new \InvalidArgumentException("NPM {$data['npm']} sudah dipakai pada baris {$this->seenIdentifiers[$identifier]} di file ini.");
                }
                $this->seenIdentifiers[$identifier] = $rowIndex + 2;

                if ($this->dryRun) {
                    $this->importedCount++;
                    continue;
                }

                $userData = [
                    'name' => $data['nama_mahasiswa'],
                    'identifier' => $data['npm'],
                    'prodi_id' => $prodi->id,
                    'email' => $data['email'] !== '' ? $data['email'] : null,
                    'password' => $data['password'],
                ];

                $this->userService->createUser($userData, 'Mahasiswa');

                $this->importedCount++;
            } catch (\Exception $e) {
                $this->errors[] = "Baris " . ($rowIndex + 2) . ": " . $e->getMessage();
            }
        }
    }

    /**
     * Aturan validasi untuk setiap baris di file Excel sebelum diproses.
     */
    public function rules(): array
    {
        return [
            'npm' => ['required', 'string', 'max:255', Rule::unique('users', 'identifier')],
            'nama_mahasiswa' => 'required|string|max:255',
            'prodi_nama' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'password' => 'required|string|min:8',
        ];
    }

    /**
     * Pesan error kustom untuk validasi yang lebih ramah pengguna.
     */
    public function customValidationMessages(): array
    {
        return [
            'npm.required' => 'Kolom NPM wajib diisi.',
            'npm.unique' => 'NPM :input sudah terdaftar di sistem.',
            'npm.max' => 'NPM maksimal 255 karakter.',
            'nama_mahasiswa.required' => 'Kolom Nama Mahasiswa wajib diisi.',
            'nama_mahasiswa.max' => 'Nama Mahasiswa maksimal 255 karakter.',
            'prodi_nama.required' => 'Kolom Prodi wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Kolom Password wajib diisi.',
            'password.min' => 'Password minimal 8 karakter.',
        ];
    }

    // Methods di bawah ini digunakan oleh UserService untuk mendapatkan
    // rekapitulasi hasil impor setelah proses selesai.

    public function getImportedCount(): int
    {
        return $this->importedCount;
    }

    public function getFailedCount(): int
    {
        return count($this->errors);
    }

    public function getErrors(): array
    {
        return $this->errors;
    }
}

