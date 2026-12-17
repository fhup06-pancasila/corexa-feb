<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\WithPagination;
use Livewire\WithFileUploads;
use App\Models\Question;
use App\Models\Prodi;
use App\Models\Subject;
use Livewire\Attributes\Url;
use App\Livewire\Forms\QuestionForm;
use App\Services\QuestionImportService;
use App\Exports\QuestionsTemplateExport;
use App\Livewire\Concerns\ReviewsImports;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Builder;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;
    use WithFileUploads;
    use ReviewsImports;

    public QuestionForm $form;

    #[Url]
    public string $search = '';
    #[Url]
    public ?int $prodiFilter = null;
    #[Url]
    public ?int $subjectFilter = null;

    public $prodis;
    public $subjects;

    public ?Question $viewingQuestion = null;
    public ?Question $editingQuestion = null;

    public $uploadedFile;
    public bool $importDuplicates = false;

    public function mount(): void
    {
        $allowedProdiIds = $this->allowedProdiIds();
        $this->prodis = Prodi::query()
            ->when($allowedProdiIds !== null, fn ($query) => $query->whereIn('id', $allowedProdiIds))
            ->orderBy('name')
            ->get();
        $this->subjects = Subject::orderBy('name')->get();
    }

    public function updating($property): void
    {
        if (in_array($property, ['search', 'prodiFilter', 'subjectFilter'])) {
            $this->resetPage();
        }
    }

    public function with(): array
    {
        $allowedProdiIds = $this->allowedProdiIds();
        $questions = Question::query()
            ->with(['prodi', 'subject', 'author', 'options', 'exactMatchAnswers'])
            ->withExists('attempts')
            ->when($allowedProdiIds !== null, fn ($query) => $query->whereIn('prodi_id', $allowedProdiIds))
            ->when($this->search, fn($query) => $query->where('question_text', 'like', "%{$this->search}%"))
            ->when($this->prodiFilter, fn($query) => $query->where('prodi_id', $this->prodiFilter))
            ->when($this->subjectFilter, fn($query) => $query->where('subject_id', $this->subjectFilter))
            ->latest()
            ->paginate(10);

        return ['questions' => $questions];
    }

    // Modal Triggers using events
    public function openCreateModal(): void
    {
        abort_if($this->allowedProdiIds() === [], 403);
        $this->editingQuestion = null;
        $this->form->resetForm();
        $this->form->options = [['text' => ''], ['text' => ''], ['text' => ''], ['text' => '']];
        $this->form->correct_option_index = 0;
        $this->dispatch('open-modal', 'question-form-modal');
    }

    public function openEditModal(int $questionId): void
    {
        $question = $this->scopedQuestions()->findOrFail($questionId);
        if ($question->isUsed()) {
            $this->addError('question', 'Soal sudah dipakai dalam ujian. Arsipkan soal lama dan buat soal baru untuk perubahan isi atau kunci.');
            return;
        }
        $this->editingQuestion = $question;
        $this->form->setQuestion($question);
        $this->dispatch('open-modal', 'question-form-modal');
    }

    public function openViewModal(int $questionId): void
    {
        $this->viewingQuestion = $this->scopedQuestions()
            ->with('options', 'subject', 'exactMatchAnswers')
            ->findOrFail($questionId);
        $this->dispatch('open-modal', 'view-question-modal');
    }

    public function openImportModal(): void
    {
        $this->reset('uploadedFile', 'importResult', 'isPreview', 'importDuplicates');
        $this->dispatch('open-modal', 'import-question-modal');
    }

    // Form Actions
    public function addOption(): void
    {
        if (count($this->form->options) < 5) {
            $this->form->options[] = ['text' => ''];
        }
    }

    public function removeOption($index): void
    {
        unset($this->form->options[$index]);
        $this->form->options = array_values($this->form->options);
    }

    public function saveQuestion(): void
    {
        $this->assertAllowedProdi($this->form->prodi_id);
        $this->form->store();
        $this->dispatch('close-modal', 'question-form-modal');
        $this->dispatch('saved', message: 'Soal berhasil ditambahkan.');
    }

    public function updateQuestion(): void
    {
        abort_unless($this->editingQuestion, 404);
        $question = $this->scopedQuestions()->findOrFail($this->editingQuestion->id);
        $this->assertAllowedProdi($this->form->prodi_id);
        $this->form->question = $question;
        $this->form->update();
        $this->dispatch('close-modal', 'question-form-modal');
        $this->dispatch('saved', message: 'Soal berhasil diperbarui.');
    }

    public function previewImport(QuestionImportService $importService): void
    {
        $this->validate(['uploadedFile' => 'required|file|mimes:xlsx,xls,csv|max:10240']);
        abort_if($this->allowedProdiIds() === [], 403);
        $this->importResult = $importService->previewQuestions($this->uploadedFile, $this->allowedProdiIds());
        $this->isPreview = true;
    }

    public function import(QuestionImportService $importService): void
    {
        $this->validate(['uploadedFile' => 'required|file|mimes:xlsx,xls,csv|max:10240']);
        abort_if($this->allowedProdiIds() === [], 403);
        $this->importResult = $importService->importQuestions($this->uploadedFile, $this->allowedProdiIds(), $this->importDuplicates);
        $this->isPreview = false;

        if ($this->importResult['success_count'] > 0 && $this->importResult['failed_count'] === 0) {
            $this->dispatch('saved', message: 'Semua soal berhasil diimpor.');
        }
    }

    public function deleteQuestion(int $questionId): void
    {
        $deleted = DB::transaction(function () use ($questionId) {
            $question = $this->scopedQuestions()->whereKey($questionId)->lockForUpdate()->firstOrFail();
            if ($question->isUsed()) {
                $this->addError('question', 'Soal yang sudah dipakai tidak dapat dihapus. Arsipkan soal jika tidak boleh dipakai lagi.');
                return false;
            }
            $question->delete();
            return true;
        });
        if (!$deleted) {
            return;
        }
        $this->dispatch('saved', message: 'Soal berhasil dihapus.');
    }

    public function archiveQuestion(int $questionId): void
    {
        $question = $this->scopedQuestions()->findOrFail($questionId);
        $question->update(['is_active' => false]);
        $this->dispatch('saved', message: 'Soal diarsipkan dan tidak akan dipilih untuk sesi baru.');
    }

    public function downloadTemplate()
    {
        return Excel::download(new QuestionsTemplateExport, 'template-impor-soal.xlsx');
    }

    /** Null berarti semua prodi khusus identifier admin; array kosong berarti tidak ada lingkup. */
    private function allowedProdiIds(): ?array
    {
        $user = auth()->user();

        return match ($user->identifier) {
            'admin' => null,
            'admin_manajemen' => [1],
            'admin_akuntansi' => [2],
            default => $user->prodi_id === null ? [] : [(int) $user->prodi_id],
        };
    }

    private function scopedQuestions(): Builder
    {
        $allowedProdiIds = $this->allowedProdiIds();

        return Question::query()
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
            Bank Soal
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
                    <h3 class="text-3xl font-bold tracking-tight text-gray-900 dark:text-gray-100">Bank Soal</h3>
                    <p class="mt-1 text-lg text-gray-600 dark:text-gray-400">Kelola semua butir soal di sini.</p>
                </div>
                <div class="flex-shrink-0 flex items-center space-x-2">
                    <x-secondary-button wire:click="openImportModal">
                        <svg class="w-5 h-5 mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16.5V9.75m0 0l-3.75 3.75M12 9.75l3.75 3.75M3.75 18A2.25 2.25 0 006 20.25h12A2.25 2.25 0 0020.25 18v-2.25a2.25 2.25 0 00-2.25-2.25H6a2.25 2.25 0 00-2.25 2.25v2.25z" /></svg>
                        Impor Soal
                    </x-secondary-button>
                    <x-primary-button wire:click="openCreateModal">
                        <svg class="w-5 h-5 mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                        Tambah Soal Baru
                    </x-primary-button>
                </div>
            </div>

            <x-input-error :messages="$errors->get('question')" />

            <!-- Filter -->
            <div class="bg-white dark:bg-gray-800 shadow-md sm:rounded-xl p-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <x-text-input wire:model.live.debounce.300ms="search" placeholder="Cari berdasarkan teks soal..." class="w-full"/>
                    <select wire:model.live="prodiFilter" class="border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm">
                        <option value="">Semua Program Studi</option>
                        @foreach($prodis as $prodi)
                            <option value="{{ $prodi->id }}">{{ $prodi->name }}</option>
                        @endforeach
                    </select>
                    <select wire:model.live="subjectFilter" class="border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm">
                        <option value="">Semua Topik/Matkul</option>
                        @foreach($subjects as $subject)
                            <option value="{{ $subject->id }}">{{ $subject->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <!-- Tabel Soal -->
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-lg sm:rounded-2xl">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <thead class="bg-gray-50 dark:bg-gray-700/50">
                        <tr>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">Pertanyaan</th>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">Prodi</th>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">Topik</th>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">Tipe</th>
                            <th scope="col" class="relative px-6 py-3"><span class="sr-only">Aksi</span></th>
                        </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                        @forelse ($questions as $question)
                            <tr wire:key="{{ $question->id }}" class="hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors">
                                <td class="px-6 py-5 font-medium text-gray-900 dark:text-gray-100">
                                    <div class="truncate max-w-lg">{{ $question->question_text }}</div>
                                    @if($question->attempts_exists)
                                        <span class="text-xs text-amber-700 dark:text-amber-300">Sudah dipakai</span>
                                    @endif
                                    @if(!$question->is_active)
                                        <span class="text-xs text-gray-500 dark:text-gray-400">Diarsipkan</span>
                                    @endif
                                </td>
                                <td class="px-6 py-5 whitespace-nowrap text-gray-500 dark:text-gray-400">{{ $question->prodi->name }}</td>
                                <td class="px-6 py-5 whitespace-nowrap text-gray-500 dark:text-gray-400">{{ $question->subject->name }}</td>
                                <td class="px-6 py-5 whitespace-nowrap text-gray-500 dark:text-gray-400">
                                    <span class="px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800 dark:bg-blue-900/50 dark:text-blue-300">{{ $question->question_format }}</span>
                                </td>
                                <td class="px-6 py-5 whitespace-nowrap text-right text-sm font-medium space-x-2">
                                    <button wire:click="openViewModal({{ $question->id }})" class="text-gray-500 hover:text-indigo-600 dark:hover:text-indigo-400">Lihat</button>
                                    @if(!$question->attempts_exists)
                                        <button wire:click="openEditModal({{ $question->id }})" class="text-indigo-600 dark:text-indigo-400 hover:underline">Edit</button>
                                        <button wire:click="deleteQuestion({{ $question->id }})" wire:confirm="Anda yakin ingin menghapus soal ini?" class="text-red-600 dark:text-red-400 hover:underline">Hapus</button>
                                    @elseif($question->is_active)
                                        <button wire:click="archiveQuestion({{ $question->id }})" wire:confirm="Arsipkan soal ini agar tidak dipakai pada sesi baru?" class="text-amber-700 dark:text-amber-300 hover:underline">Arsipkan</button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-6 py-8 text-center text-md text-gray-500 dark:text-gray-400">Tidak ada soal ditemukan. Coba ubah filter Anda.</td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if($questions->hasPages())
                    <div class="p-4 bg-gray-50 dark:bg-gray-700/50 border-t border-gray-200 dark:border-gray-700">
                        {{ $questions->links() }}
                    </div>
                @endif
            </div>

        </div>
    </div>

    <!-- Universal Modal Form -->
    <x-modal name="question-form-modal">
        <form wire:submit="{{ $editingQuestion ? 'updateQuestion' : 'saveQuestion' }}" class="p-6">
            <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">
                {{ $editingQuestion ? 'Edit Soal' : 'Tambah Soal Baru' }}
            </h2>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                {{ $editingQuestion ? 'Perbarui detail soal di bawah ini.' : 'Isi semua detail soal di bawah ini.' }}
            </p>
            <x-input-error :messages="$errors->get('question')" class="mt-2" />

            <div class="mt-6 space-y-4">
                <div>
                    <x-input-label for="prodi" value="Program Studi" />
                    <select wire:model="form.prodi_id" id="prodi" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm">
                        <option value="">Pilih Prodi</option>
                        @foreach($prodis as $prodi) <option value="{{ $prodi->id }}">{{ $prodi->name }}</option> @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('form.prodi_id')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="subject" value="Topik / Mata Kuliah" />
                    <select wire:model="form.subject_id" id="subject" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm">
                        <option value="">Pilih Topik</option>
                        @foreach($subjects as $subject) <option value="{{ $subject->id }}">{{ $subject->name }}</option> @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('form.subject_id')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="question_format" value="Ragam Soal" />
                    <select wire:model.live="form.question_format" id="question_format" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm">
                        <option value="A">Pilihan Ganda Biasa</option>
                        <option value="B">Hubungan Sebab-Akibat</option>
                        <option value="C">Melengkapi Berganda</option>
                    </select>
                </div>
                <div>
                    <x-input-label for="question_text" value="Butir Pertanyaan" />
                    <textarea wire:model="form.question_text" id="question_text" rows="4" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm"></textarea>
                    <x-input-error :messages="$errors->get('form.question_text')" class="mt-2" />
                </div>
                <!-- Tambahan Field Metadata -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-4 border-t border-gray-200 dark:border-gray-700">
                    <div>
                        <x-input-label for="tik" value="CPL (Opsional)" />
                        <x-text-input wire:model="form.tik" id="tik" class="mt-1 block w-full" type="text" />
                        <x-input-error :messages="$errors->get('form.tik')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="topic_module" value="Modul/Topik Belajar (Opsional)" />
                        <x-text-input wire:model="form.topic_module" id="topic_module" class="mt-1 block w-full" type="text" />
                        <x-input-error :messages="$errors->get('form.topic_module')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="cognitive_level" value="Level Kognitif" />
                        <select wire:model="form.cognitive_level" id="cognitive_level" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm">
                            <option value="C1">C1</option> <option value="C2">C2</option> <option value="C3">C3</option>
                            <option value="C4">C4</option> <option value="C5">C5</option> <option value="C6">C6</option>
                        </select>
                        <x-input-error :messages="$errors->get('form.cognitive_level')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="difficulty_level" value="Tingkat Kesukaran" />
                        <select wire:model="form.difficulty_level" id="difficulty_level" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm">
                            <option value="Md">Mudah (Md)</option>
                            <option value="Sd">Sedang (Sd)</option>
                            <option value="Sk">Sukar (Sk)</option>
                        </select>
                        <x-input-error :messages="$errors->get('form.difficulty_level')" class="mt-2" />
                    </div>
                    <div class="col-span-full">
                        <x-input-label for="indicator" value="Indikator Soal (Opsional)" />
                        <textarea wire:model="form.indicator" id="indicator" rows="2" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm"></textarea>
                        <x-input-error :messages="$errors->get('form.indicator')" class="mt-2" />
                    </div>
                </div>

                <!-- Kolom Penjelasan Jawaban -->
                <div class="pt-4 border-t border-gray-200 dark:border-gray-700">
                    <x-input-label for="explanation" value="Penjelasan Jawaban (Opsional)" />
                    <textarea wire:model="form.explanation" id="explanation" rows="3" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm"></textarea>
                    <x-input-error :messages="$errors->get('form.explanation')" class="mt-2" />
                </div>

                <!-- Conditional Answer Fields -->
                <h3 class="text-md font-medium text-gray-900 dark:text-gray-100 pt-4 border-t border-gray-200 dark:border-gray-700">Pilihan Jawaban</h3>
                <div class="space-y-3">
                    @foreach($form->options as $index => $option)
                        <div class="flex items-center space-x-2" wire:key="option-{{ $index }}">
                            <input type="radio" wire:model="form.correct_option_index" value="{{ $index }}" id="correct_option_{{ $index }}" class="text-indigo-600 focus:ring-indigo-500 dark:bg-gray-900 border-gray-300 dark:border-gray-700">
                            <div class="flex-grow">
                                <x-text-input wire:model="form.options.{{ $index }}.text" class="w-full" placeholder="Teks opsi {{ $index + 1 }}"/>
                                <x-input-error :messages="$errors->get('form.options.'.$index.'.text')" class="mt-1" />
                            </div>
                            <button type="button" wire:click="removeOption({{ $index }})" class="text-gray-400 hover:text-red-500">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                            </button>
                        </div>
                    @endforeach
                </div>
                <x-input-error :messages="$errors->get('form.correct_option_index')" class="mt-2" />
                <x-secondary-button type="button" wire:click="addOption">+ Tambah Opsi</x-secondary-button>
            </div>

            <div class="mt-6 flex justify-end">
                <x-secondary-button x-on:click="$dispatch('close')">Batal</x-secondary-button>
                <x-primary-button class="ms-3">
                    {{ $editingQuestion ? 'Perbarui Soal' : 'Simpan Soal' }}
                </x-primary-button>
            </div>
        </form>
    </x-modal>

    <!-- Modal: Lihat Soal -->
    <x-modal name="view-question-modal">
        <div class="p-6">
            @if($viewingQuestion)
                <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">{{ $viewingQuestion->subject->name }}</h2>
                <div class="mt-4 prose dark:prose-invert max-w-none">
                    <p>{{ $viewingQuestion->question_text }}</p>

                    @if(in_array($viewingQuestion->question_format, ['A','B','C']))
                        <ul class="mt-4 space-y-2">
                            @foreach($viewingQuestion->options as $option)
                                <li class="{{ $option->is_correct ? 'font-bold text-green-600 dark:text-green-400' : '' }}">
                                    {{ $option->option_text }}
                                    @if($option->is_correct) <span class="text-xs">(Jawaban Benar)</span> @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    <div class="mt-4 border-t border-gray-200 dark:border-gray-700 pt-4">
                        <h4 class="font-semibold">Penjelasan:</h4>
                        <p>{{ $viewingQuestion->explanation ?: 'Tidak ada penjelasan.' }}</p>
                    </div>
                </div>
            @endif
            <div class="mt-6 flex justify-end">
                <x-secondary-button x-on:click="$dispatch('close')">Tutup</x-secondary-button>
            </div>
        </div>
    </x-modal>

    <!-- Modal: Impor Soal -->
    <x-modal name="import-question-modal">
        <form wire:submit="previewImport" class="p-6">
            <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">Impor Soal dari Excel</h2>
            <div class="mt-4">
                <p class="text-sm text-gray-600 dark:text-gray-400">Unggah file .xlsx, .xls, atau .csv sesuai template. Isi soal pada sheet pertama; sheet petunjuk tidak diimpor.</p>

                <div class="mt-4">
                    <x-secondary-button type="button" wire:click="downloadTemplate">
                        <svg class="w-5 h-5 mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
                        </svg>
                        Unduh Template
                    </x-secondary-button>
                </div>

                <div class="mt-6">
                    <x-input-label for="file_upload" value="Pilih File Excel" />
                    <input type="file" wire:model="uploadedFile" id="file_upload" class="mt-1 block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100"/>
                    <x-input-error :messages="$errors->get('uploadedFile')" class="mt-2" />
                </div>

                <div wire:loading wire:target="uploadedFile" class="mt-2 text-sm text-gray-500">
                    Mengunggah file...
                </div>
            </div>

            @if($importResult)
                <x-import-result :result="$importResult" :is-preview="$isPreview" />
            @endif
            @if($importResult && $isPreview && $importResult['duplicate_count'] > 0)
                <label class="mt-3 flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                    <input type="checkbox" wire:model="importDuplicates" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900">
                    Simpan juga soal yang sudah ada (bawaan: dilewati)
                </label>
            @endif

            <div class="mt-6 flex justify-end">
                <x-secondary-button x-on:click="$dispatch('close')">Batal</x-secondary-button>
                @if($importResult && $isPreview && ($importResult['success_count'] > 0 || ($importResult['duplicate_count'] ?? 0) > 0))
                    <x-primary-button type="button" wire:click="import" class="ms-3" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="import">Simpan Data yang Valid</span>
                        <span wire:loading wire:target="import">Menyimpan...</span>
                    </x-primary-button>
                @else
                    <x-primary-button class="ms-3" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="previewImport">Periksa File</span>
                        <span wire:loading wire:target="previewImport">Memeriksa...</span>
                    </x-primary-button>
                @endif
            </div>
        </form>
    </x-modal>

</div>

