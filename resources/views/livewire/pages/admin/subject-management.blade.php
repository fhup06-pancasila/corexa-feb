<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\WithPagination;
use App\Models\Subject;
use Livewire\Attributes\Url;
use App\Livewire\Forms\SubjectForm;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    public SubjectForm $form;

    #[Url]
    public string $search = '';

    public ?Subject $editingSubject = null;

    public function with(): array
    {
        $subjects = Subject::query()
            ->when($this->search, fn($query) =>
            $query->where('name', 'like', "%{$this->search}%")
                ->orWhere('code', 'like', "%{$this->search}%")
            )
            ->latest()
            ->paginate(10);

        return ['subjects' => $subjects];
    }

    // Modal Triggers
    public function openCreateModal(): void
    {
        $this->editingSubject = null;
        $this->form->resetForm();
        $this->dispatch('open-modal', 'subject-form-modal');
    }

    public function openEditModal(Subject $subject): void
    {
        $this->editingSubject = $subject;
        $this->form->setSubject($subject);
        $this->dispatch('open-modal', 'subject-form-modal');
    }

    // Form Actions
    public function save(): void
    {
        if ($this->editingSubject) {
            $this->form->update();
            $this->dispatch('saved', message: 'Mata Kuliah berhasil diperbarui.');
        } else {
            $this->form->store();
            $this->dispatch('saved', message: 'Mata Kuliah berhasil ditambahkan.');
        }
        $this->dispatch('close-modal', 'subject-form-modal');
    }

    public function deleteSubject(Subject $subject): void
    {
        // Pencegahan: jangan hapus subject jika masih ada soal terdaftar
        if ($subject->questions()->exists() || $subject->examRules()->exists()) {
            $this->dispatch('saved', message: 'Error: Mata Kuliah tidak dapat dihapus karena sudah digunakan di soal atau ujian.');
            return;
        }
        $subject->delete();
        $this->dispatch('saved', message: 'Mata Kuliah berhasil dihapus.');
    }
}; ?>

<div>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            Manajemen Mata Kuliah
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
                    <h3 class="text-3xl font-bold tracking-tight text-gray-900 dark:text-gray-100">Manajemen Mata Kuliah</h3>
                    <p class="mt-1 text-lg text-gray-600 dark:text-gray-400">Kelola data master Mata Kuliah (Topik Soal) di sini.</p>
                </div>
                <div class="flex-shrink-0">
                    <x-primary-button wire:click="openCreateModal">
                        <svg class="w-5 h-5 mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                        Tambah Matkul Baru
                    </x-primary-button>
                </div>
            </div>

            <!-- Filter -->
            <div class="bg-white dark:bg-gray-800 shadow-md sm:rounded-xl p-4">
                <x-text-input wire:model.live.debounce.300ms="search" placeholder="Cari nama atau kode mata kuliah..." class="w-full"/>
            </div>

            <!-- Tabel Mata Kuliah -->
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-lg sm:rounded-2xl">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <thead class="bg-gray-50 dark:bg-gray-700/50">
                        <tr>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase">Nama Mata Kuliah</th>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase">Kode</th>
                            <th scope="col" class="relative px-6 py-3"><span class="sr-only">Aksi</span></th>
                        </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @forelse ($subjects as $subject)
                            <tr wire:key="{{ $subject->id }}" class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-gray-100">{{ $subject->name }}</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">{{ $subject->code }}</td>
                                <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium space-x-2">
                                    <button wire:click="openEditModal({{ $subject->id }})" class="text-indigo-600 dark:text-indigo-400 hover:underline">Edit</button>
                                    <button wire:click="deleteSubject({{ $subject->id }})" wire:confirm="Anda yakin ingin menghapus mata kuliah ini?" class="text-red-600 dark:text-red-400 hover:underline">Hapus</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-6 py-8 text-center text-sm text-gray-500 dark:text-gray-400">Tidak ada data mata kuliah ditemukan.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if($subjects->hasPages())
                    <div class="p-4 bg-gray-50 dark:bg-gray-700/50 border-t dark:border-gray-700">{{ $subjects->links() }}</div>
                @endif
            </div>
        </div>
    </div>

    <!-- Modal Form Mata Kuliah -->
    <x-modal name="subject-form-modal">
        <form wire:submit="save" class="p-6">
            <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">{{ $editingSubject ? 'Edit Mata Kuliah' : 'Tambah Mata Kuliah Baru' }}</h2>
            <div class="mt-6 space-y-4">
                <div>
                    <x-input-label for="subject_name" value="Nama Mata Kuliah" />
                    <x-text-input wire:model="form.name" id="subject_name" class="mt-1 block w-full" type="text" />
                    <x-input-error :messages="$errors->get('form.name')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="code" value="Kode Mata Kuliah" />
                    <x-text-input wire:model="form.code" id="code" class="mt-1 block w-full" type="text" />
                    <x-input-error :messages="$errors->get('form.code')" class="mt-2" />
                </div>
            </div>
            <div class="mt-6 flex justify-end">
                <x-secondary-button type="button" x-on:click="$dispatch('close')">Batal</x-secondary-button>
                <x-primary-button class="ms-3">{{ $editingSubject ? 'Perbarui' : 'Simpan' }}</x-primary-button>
            </div>
        </form>
    </x-modal>
</div>
