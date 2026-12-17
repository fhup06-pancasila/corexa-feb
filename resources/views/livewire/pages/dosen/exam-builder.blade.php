<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\WithPagination;
use App\Models\Exam;
use App\Models\Prodi;
use App\Models\Subject;
use App\Models\Question;
use App\Models\CertificateTemplate;
use App\Livewire\Forms\ExamForm;
use App\Services\ExamService;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\Builder;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    public ExamForm $form;

    public $prodis;
    public $subjects;
    public $templates;

    public ?Exam $editingExam = null;

    public function mount(): void
    {
        $this->prodis = $this->scopedProdis()->orderBy('name')->get();
        $this->subjects = Subject::orderBy('name')->get();
        $this->templates = CertificateTemplate::orderBy('name')->get();
    }

    public function with(): array
    {
        $exams = $this->scopedExams()
            ->with(['prodi', 'creator'])
            ->withSum('rules', 'question_count')
            ->latest()
            ->paginate(10);

        return ['exams' => $exams];
    }

    // Modal Triggers
    public function openCreateModal(): void
    {
        abort_if($this->allowedProdiIds() === [], 403);
        $this->editingExam = null;
        $this->form->resetForm();
        $this->dispatch('open-modal', 'exam-form-modal');
    }

    public function openEditModal(int $examId): void
    {
        $exam = $this->scopedExams()->findOrFail($examId);
        $this->editingExam = $exam;
        $this->form->setExam($exam);
        $this->dispatch('open-modal', 'exam-form-modal');
    }

    // Form Actions
    public function save(): void
    {
        $this->assertAllowedProdi($this->form->prodi_id);

        if ($this->editingExam) {
            $exam = $this->scopedExams()->with('rules')->findOrFail($this->editingExam->id);
            $this->editingExam = $exam;
            $this->form->exam = $exam;
        }

        // 1. Jalankan validasi dasar dari Form Object
        $this->form->validate();

        // 2. Jalankan validasi kustom untuk ketersediaan soal
        $this->validateQuestionAvailability();

        // 3. Jika semua validasi lolos, lanjutkan penyimpanan
        if ($this->editingExam) {
            $this->form->update(app(ExamService::class));
            $this->dispatch('saved', message: 'Ujian berhasil diperbarui.');
        } else {
            $this->form->store(app(ExamService::class));
            $this->dispatch('saved', message: 'Ujian berhasil ditambahkan.');
        }
        $this->dispatch('close-modal', 'exam-form-modal');
    }

    /**
     * Validasi kustom untuk memastikan Bank Soal memiliki cukup soal.
     */
    protected function validateQuestionAvailability(): void
    {
        $errors = [];
        if ($this->form->prodi_id) {
            foreach ($this->form->rules as $index => $rule) {
                if (empty($rule['subject_id']) || empty($rule['question_count'])) {
                    continue;
                }

                $availableQuestions = Question::where('prodi_id', $this->form->prodi_id)
                    ->where('subject_id', $rule['subject_id'])
                    ->where('is_active', true)
                    ->count();

                if ($availableQuestions < $rule['question_count']) {
                    $errors["form.rules.{$index}.question_count"] = "Bank soal hanya memiliki {$availableQuestions} soal.";
                }
            }
        }

        if (!empty($errors)) {
            throw ValidationException::withMessages($errors);
        }
    }

    public function addRule(): void
    {
        $this->form->rules[] = ['subject_id' => '', 'question_count' => 5];
    }

    public function removeRule($index): void
    {
        unset($this->form->rules[$index]);
        $this->form->rules = array_values($this->form->rules);
    }

    public function deleteExam(int $examId): void
    {
        $exam = $this->scopedExams()->findOrFail($examId);
        $exam->delete();
        $this->dispatch('saved', message: 'Ujian berhasil dihapus.');
    }

    // Helper untuk status
    public function getStatus($exam)
    {
        if (now()->lt($exam->start_time)) {
            return ['text' => 'Terjadwal', 'color' => 'bg-blue-100 text-blue-800 dark:bg-blue-900/50 dark:text-blue-300'];
        } elseif (now()->between($exam->start_time, $exam->end_time)) {
            return ['text' => 'Sedang Berlangsung', 'color' => 'bg-green-100 text-green-800 dark:bg-green-900/50 dark:text-green-300'];
        } else {
            return ['text' => 'Selesai', 'color' => 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300'];
        }
    }

    /** Null berarti semua prodi khusus identifier admin. */
    private function allowedProdiIds(): ?array
    {
        $user = auth()->user();

        return match ($user->identifier) {
            'admin' => null,
            'admin_manajemen' => $this->prodiIdsByName('Manajemen'),
            'admin_akuntansi' => $this->prodiIdsByName('Akuntansi'),
            default => $user->hasRole('Dosen') && $user->prodi_id !== null
                ? [(int) $user->prodi_id]
                : [],
        };
    }

    private function prodiIdsByName(string $name): array
    {
        $id = Prodi::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->value('id');

        return $id === null ? [] : [(int) $id];
    }

    private function scopedProdis(): Builder
    {
        $allowedProdiIds = $this->allowedProdiIds();

        return Prodi::query()
            ->when($allowedProdiIds !== null, fn ($query) => $query->whereIn('id', $allowedProdiIds));
    }

    private function scopedExams(): Builder
    {
        $allowedProdiIds = $this->allowedProdiIds();

        return Exam::query()
            ->when($allowedProdiIds !== null, fn ($query) => $query->whereIn('prodi_id', $allowedProdiIds));
    }

    private function assertAllowedProdi(mixed $prodiId): void
    {
        $allowedProdiIds = $this->allowedProdiIds();
        abort_unless($allowedProdiIds === null || in_array((int) $prodiId, $allowedProdiIds, true), 403);
    }
}; ?>

<div>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            Manajemen Ujian
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-12xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <!-- Notifikasi -->
            <div x-data="{ show: false, message: '' }" x-on:saved.window="show = true; message = $event.detail.message; setTimeout(() => show = false, 3000)" x-show="show" x-transition class="fixed top-24 right-10 bg-green-500 text-white py-2 px-4 rounded-lg shadow-lg z-50" style="display: none;">
                <p x-text="message"></p>
            </div>

            <!-- Header Aksi -->
            <div class="flex flex-col md:flex-row justify-between items-center gap-4">
                <div>
                    <h3 class="text-3xl font-bold tracking-tight text-gray-900 dark:text-gray-100">Manajemen Ujian</h3>
                    <p class="mt-1 text-lg text-gray-600 dark:text-gray-400">Buat dan konfigurasikan paket ujian di sini.</p>
                </div>
                <div class="flex-shrink-0">
                    <x-primary-button wire:click="openCreateModal">
                        <svg class="w-5 h-5 mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                        Buat Ujian Baru
                    </x-primary-button>
                </div>
            </div>

            <!-- Daftar Ujian -->
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-lg sm:rounded-2xl">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <thead class="bg-gray-50 dark:bg-gray-700/50">
                        <tr>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">Judul Ujian</th>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">Prodi</th>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">Total Soal</th>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">Status</th>
                            <th scope="col" class="relative px-6 py-3"><span class="sr-only">Aksi</span></th>
                        </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                        @forelse ($exams as $exam)
                            @php $status = $this->getStatus($exam); @endphp
                            <tr wire:key="{{ $exam->id }}" class="hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors">
                                <td class="px-6 py-5 font-medium text-gray-900 dark:text-gray-100">{{ $exam->title }}</td>
                                <td class="px-6 py-5 whitespace-nowrap text-gray-500 dark:text-gray-400">{{ $exam->prodi->name }}</td>
                                <td class="px-6 py-5 whitespace-nowrap text-gray-500 dark:text-gray-400">{{ $exam->rules_sum_question_count }}</td>
                                <td class="px-6 py-5 whitespace-nowrap"><span class="px-2 py-1 text-xs font-semibold rounded-full {{ $status['color'] }}">{{ $status['text'] }}</span></td>
                                <td class="px-6 py-5 whitespace-nowrap text-right text-sm font-medium space-x-2">
                                    <a href="{{ route('panel.exams.monitor', $exam) }}" wire:navigate class="text-gray-500 hover:text-indigo-600 dark:hover:text-indigo-400">Monitor</a>
                                    <button wire:click="openEditModal({{ $exam->id }})" class="text-indigo-600 dark:text-indigo-400 hover:underline">Edit</button>
                                    <button wire:click="deleteExam({{ $exam->id }})" wire:confirm="Anda yakin ingin menghapus ujian ini? Ini akan menghapus semua data terkait." class="text-red-600 dark:text-red-400 hover:underline">Hapus</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-6 py-8 text-center text-md text-gray-500 dark:text-gray-400">Belum ada ujian yang dibuat.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if($exams->hasPages())
                    <div class="p-4 bg-gray-50 dark:bg-gray-700/50 border-t border-gray-200 dark:border-gray-700">{{ $exams->links() }}</div>
                @endif
            </div>

        </div>
    </div>

    <!-- Modal Form Ujian -->
    <x-modal name="exam-form-modal" max-width="2xl">
        <form wire:submit="save" class="p-6">
            <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">{{ $editingExam ? 'Edit Ujian' : 'Buat Ujian Baru' }}</h2>
            <div class="mt-6 space-y-4">
                <div>
                    <x-input-label for="title" value="Judul Ujian" />
                    <x-text-input wire:model="form.title" id="title" class="mt-1 block w-full" type="text" />
                    <x-input-error :messages="$errors->get('form.title')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="description" value="Deskripsi (Opsional)" />
                    <textarea wire:model="form.description" id="description" rows="3" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm"></textarea>
                    <x-input-error :messages="$errors->get('form.description')" class="mt-2" />
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <x-input-label for="prodi_id" value="Target Program Studi" />
                        <select wire:model="form.prodi_id" id="prodi_id" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md shadow-sm">
                            <option value="">Pilih Prodi</option>
                            @foreach($prodis as $prodi) <option value="{{ $prodi->id }}">{{ $prodi->name }}</option> @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('form.prodi_id')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="passing_grade" value="Nilai Ambang Batas (%)" />
                        <x-text-input wire:model="form.passing_grade" id="passing_grade" class="mt-1 block w-full" type="number" min="0" max="100" />
                        <x-input-error :messages="$errors->get('form.passing_grade')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="duration_minutes" value="Durasi (Menit)" />
                        <x-text-input wire:model="form.duration_minutes" id="duration_minutes" class="mt-1 block w-full" type="number" min="100" max="100" readonly />
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Durasi ujian ditetapkan 100 menit.</p>
                        <x-input-error :messages="$errors->get('form.duration_minutes')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="certificate_template_id" value="Template Sertifikat (Opsional)" />
                        <select wire:model="form.certificate_template_id" id="certificate_template_id" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md shadow-sm">
                            <option value="">Tidak Ada Sertifikat</option>
                            @foreach($templates as $template) <option value="{{ $template->id }}">{{ $template->name }}</option> @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('form.certificate_template_id')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="start_time" value="Waktu Mulai Ujian" />
                        <x-text-input wire:model="form.start_time" id="start_time" class="mt-1 block w-full" type="datetime-local" />
                        <x-input-error :messages="$errors->get('form.start_time')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="end_time" value="Waktu Selesai Ujian" />
                        <x-text-input wire:model="form.end_time" id="end_time" class="mt-1 block w-full" type="datetime-local" />
                        <x-input-error :messages="$errors->get('form.end_time')" class="mt-2" />
                    </div>
                </div>

                <!-- Aturan "Resep" Soal -->
                <div class="pt-4 border-t border-gray-200 dark:border-gray-700">
                    <h3 class="text-md font-medium text-gray-900 dark:text-gray-100">Aturan Pengambilan Soal</h3>
                    <div class="mt-2 space-y-3">
                        @foreach($form->rules as $index => $rule)
                            <div class="flex items-center space-x-2 p-2 bg-gray-50 dark:bg-gray-700/50 rounded-md" wire:key="rule-{{ $index }}">
                                <div class="flex-grow">
                                    <select wire:model="form.rules.{{ $index }}.subject_id" class="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md shadow-sm">
                                        <option value="">Pilih Topik</option>
                                        @foreach($subjects as $subject) <option value="{{ $subject->id }}">{{ $subject->name }}</option> @endforeach
                                    </select>
                                    <x-input-error :messages="$errors->get('form.rules.'.$index.'.subject_id')" class="mt-1" />
                                </div>
                                <div class="w-40">
                                    <x-text-input wire:model="form.rules.{{ $index }}.question_count" type="number" min="1" placeholder="Jumlah Soal" class="w-full"/>
                                    <x-input-error :messages="$errors->get('form.rules.'.$index.'.question_count')" class="mt-1" />
                                </div>
                                <button type="button" wire:click="removeRule({{ $index }})" class="text-gray-400 hover:text-red-500">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                </button>
                            </div>
                        @endforeach
                    </div>
                    <x-input-error :messages="$errors->get('form.rules')" class="mt-2" />
                    <x-secondary-button type="button" wire:click="addRule" class="mt-2">+ Tambah Aturan</x-secondary-button>
                </div>

            </div>
            <div class="mt-6 flex justify-end">
                <x-secondary-button x-on:click="$dispatch('close')">Batal</x-secondary-button>
                <x-primary-button class="ms-3">{{ $editingExam ? 'Perbarui Ujian' : 'Simpan Ujian' }}</x-primary-button>
            </div>
        </form>
    </x-modal>
</div>

