<?php

namespace App\Imports;

use App\Exports\QuestionsTemplateSheet;
use App\Models\Prodi;
use App\Models\Question;
use App\Models\Subject;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Row;

class QuestionsImport implements OnEachRow, WithHeadingRow, WithChunkReading, WithMultipleSheets, SkipsEmptyRows
{
    private int $successCount = 0;
    private int $failedCount = 0;
    private array $errors = [];
    private array $duplicates = [];
    /** @var array<string, array<string, string>> sidik soal per "prodi:topik" => asal soal */
    private array $fingerprints = [];

    private $prodis;
    private $subjects;
    private ?array $allowedProdiIds;

    /**
     * @param bool $dryRun Periksa file tanpa menyimpan apa pun.
     * @param bool $importDuplicates Simpan juga soal yang sudah ada.
     */
    public function __construct(
        ?array $allowedProdiIds,
        private readonly bool $dryRun = false,
        private readonly bool $importDuplicates = false,
    ) {
        $this->allowedProdiIds = $allowedProdiIds;
        $this->prodis = Prodi::all()->mapWithKeys(fn ($prodi) => [strtolower($prodi->name) => (int) $prodi->id]);
        $this->subjects = Subject::all()->mapWithKeys(fn ($subject) => [strtolower($subject->name) => $subject->id]);
    }

    public function sheets(): array
    {
        // Sheet kedua pada template resmi hanya berisi petunjuk pengisian.
        return [0 => $this];
    }

    public function onRow(Row $row): void
    {
        $rowNumber = $row->getIndex();
        $values = $row->toArray();

        try {
            $data = [];
            foreach ((new QuestionsTemplateSheet())->headings() as $column) {
                $data[$column] = trim((string) ($values[$column] ?? ''));
            }

            $validator = Validator::make($data, $this->rules(), $this->messages());
            if ($validator->fails()) {
                throw new \InvalidArgumentException(implode(' ', $validator->errors()->all()));
            }

            $correctKey = strtoupper($data['kunci_jawaban']);
            if ($data['opsi_'.strtolower($correctKey)] === '') {
                throw new \InvalidArgumentException("Kunci jawaban {$correctKey} menunjuk ke opsi {$correctKey} yang kosong.");
            }

            $prodiId = $this->prodis->get(strtolower($data['prodi_nama']));
            $subjectId = $this->subjects->get(strtolower($data['subject_nama']));

            if (!$prodiId) {
                throw new \InvalidArgumentException("Program Studi '{$data['prodi_nama']}' tidak ditemukan di database.");
            }
            if ($this->allowedProdiIds !== null && !in_array((int) $prodiId, $this->allowedProdiIds, true)) {
                throw new \InvalidArgumentException("Program Studi '{$data['prodi_nama']}' berada di luar lingkup akses Anda.");
            }
            if (!$subjectId) {
                throw new \InvalidArgumentException("Mata Kuliah/Topik '{$data['subject_nama']}' tidak ditemukan di database.");
            }

            $origin = $this->registerFingerprint((int) $prodiId, (int) $subjectId, $data, $rowNumber);
            if ($origin !== null) {
                $this->duplicates[] = "Baris {$rowNumber}: soal sama dengan {$origin}.";
                if (!$this->importDuplicates) {
                    return;
                }
            }

            if ($this->dryRun) {
                $this->successCount++;
                return;
            }

            DB::transaction(function () use ($data, $prodiId, $subjectId, $correctKey) {
                $question = Question::create([
                    'user_id' => auth()->id(),
                    'prodi_id' => $prodiId,
                    'subject_id' => $subjectId,
                    'question_text' => $data['butir_soal'],
                    'question_format' => strtoupper($data['ragam_soal']),
                    'explanation' => $data['penjelasan_jawaban'],
                    'tik' => $data['cpl'] !== '' ? $data['cpl'] : null,
                    'cognitive_level' => $data['level_kognitif'] !== '' ? $data['level_kognitif'] : null,
                    'difficulty_level' => $data['tingkat_kesukaran'] !== '' ? $data['tingkat_kesukaran'] : null,
                    'indicator' => $data['indikator'] !== '' ? $data['indikator'] : null,
                ]);

                foreach (['A', 'B', 'C', 'D', 'E'] as $key) {
                    $text = $data['opsi_'.strtolower($key)];
                    if ($text !== '') {
                        $question->options()->create([
                            'option_text' => $text,
                            'is_correct' => $key === $correctKey,
                        ]);
                    }
                }
            });

            $this->successCount++;
        } catch (\Exception $e) {
            $this->failedCount++;
            $this->errors[] = "Baris {$rowNumber}: {$e->getMessage()}";
        }
    }

    /** Catat sidik soal; kembalikan asal soal yang sama bila sudah ada di bank soal atau di baris sebelumnya. */
    private function registerFingerprint(int $prodiId, int $subjectId, array $data, int $rowNumber): ?string
    {
        $scope = "{$prodiId}:{$subjectId}";
        if (!isset($this->fingerprints[$scope])) {
            $this->fingerprints[$scope] = [];
            Question::where('prodi_id', $prodiId)
                ->where('subject_id', $subjectId)
                ->where('is_active', true)
                ->with('options:id,question_id,option_text')
                ->select(['id', 'question_text'])
                ->get()
                ->each(function (Question $question) use ($scope) {
                    $key = self::fingerprint($question->question_text, $question->options->pluck('option_text')->all());
                    $this->fingerprints[$scope][$key] ??= "soal #{$question->id} di bank soal";
                });
        }

        $options = array_map(fn ($key) => $data['opsi_'.$key], ['a', 'b', 'c', 'd', 'e']);
        $key = self::fingerprint($data['butir_soal'], $options);
        $origin = $this->fingerprints[$scope][$key] ?? null;
        $this->fingerprints[$scope][$key] ??= "baris {$rowNumber} pada file ini";

        return $origin;
    }

    /** Huruf besar/kecil, spasi berlebih, dan urutan opsi tidak membuat soal dianggap berbeda. */
    public static function fingerprint(string $questionText, array $options): string
    {
        $normalize = fn (?string $text): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $text)));
        $options = array_values(array_filter(array_map($normalize, $options), fn ($text) => $text !== ''));
        sort($options, SORT_STRING);

        return hash('sha256', json_encode([$normalize($questionText), $options], JSON_INVALID_UTF8_SUBSTITUTE));
    }

    public function rules(): array
    {
        return [
            'prodi_nama' => 'required|string',
            'subject_nama' => 'required|string',
            'ragam_soal' => 'required|string|in:A,B,C',
            'butir_soal' => 'required|string',
            'opsi_a' => 'required|string',
            'opsi_b' => 'required|string',
            'opsi_c' => 'required|string',
            'opsi_d' => 'required|string',
            'opsi_e' => 'nullable|string',
            'kunci_jawaban' => 'required|string|in:A,B,C,D,E,a,b,c,d,e',
            'penjelasan_jawaban' => 'required|string',
            'cpl' => 'nullable|string|max:255',
            'level_kognitif' => 'nullable|string|in:C1,C2,C3,C4,C5,C6',
            'tingkat_kesukaran' => 'nullable|string|in:Md,Sd,Sk',
            'indikator' => 'nullable|string',
        ];
    }

    private function messages(): array
    {
        return [
            'required' => 'Kolom :attribute wajib diisi.',
            'in' => 'Isi kolom :attribute tidak sesuai pilihan pada petunjuk template.',
            'cpl.max' => 'Kolom cpl maksimal 255 karakter.',
        ];
    }

    public function chunkSize(): int
    {
        return 100;
    }

    public function getSuccessCount(): int
    {
        return $this->successCount;
    }

    public function getFailedCount(): int
    {
        return $this->failedCount;
    }

    public function getDuplicates(): array
    {
        return $this->duplicates;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }
}
