<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\WithPagination;
use App\Models\CertificateTemplate;
use Livewire\Attributes\Url;
use App\Livewire\Forms\TemplateForm;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    public TemplateForm $form;

    #[Url]
    public string $search = '';

    public ?CertificateTemplate $editingTemplate = null;

    public function with(): array
    {
        $templates = CertificateTemplate::query()
            ->when($this->search, fn($query) =>
            $query->where('name', 'like', "%{$this->search}%")
                ->orWhere('path', 'like', "%{$this->search}%")
            )
            ->latest()
            ->paginate(10);

        return ['templates' => $templates];
    }

    // Modal Triggers
    public function openCreateModal(): void
    {
        $this->editingTemplate = null;
        $this->form->resetForm();
        $this->dispatch('open-modal', 'template-form-modal');
    }

    public function openEditModal(CertificateTemplate $template): void
    {
        $this->editingTemplate = $template;
        $this->form->setTemplate($template);
        $this->dispatch('open-modal', 'template-form-modal');
    }

    // Form Actions
    public function save(): void
    {
        if ($this->editingTemplate) {
            $this->form->update();
            $this->dispatch('saved', message: 'Template berhasil diperbarui.');
        } else {
            $this->form->store();
            $this->dispatch('saved', message: 'Template berhasil ditambahkan.');
        }
        $this->dispatch('close-modal', 'template-form-modal');
    }

    public function deleteTemplate(CertificateTemplate $template): void
    {
        // Pencegahan: jangan hapus template jika masih digunakan oleh ujian
        if ($template->exams()->exists()) {
            $this->dispatch('saved', message: 'Error: Template tidak dapat dihapus karena sedang digunakan oleh satu atau lebih ujian.');
            return;
        }
        $template->delete();
        $this->dispatch('saved', message: 'Template berhasil dihapus.');
    }
}; ?>

<div>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            Manajemen Template Sertifikat
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <!-- Notifikasi -->
            <div x-data="{ show: false, message: '' }" x-on:saved.window="show = true; message = $event.detail.message; setTimeout(() => show = false, 3000)" x-show="show" x-transition class="fixed top-24 right-10 bg-green-500 text-white py-2 px-4 rounded-lg shadow-lg z-50" style="display: none;">
                <p x-text="message"></p>
            </div>

            <!-- Header Aksi -->
            <div class="flex flex-col md:flex-row justify-between items-center gap-4">
                <div>
                    <h3 class="text-3xl font-bold tracking-tight text-gray-900 dark:text-gray-100">Manajemen Template</h3>
                    <p class="mt-1 text-lg text-gray-600 dark:text-gray-400">Kelola desain atau template untuk sertifikat di sini.</p>
                </div>
                <div class="flex-shrink-0">
                    <x-primary-button wire:click="openCreateModal">
                        <svg class="w-5 h-5 mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                        Tambah Template Baru
                    </x-primary-button>
                </div>
            </div>

            <!-- Filter -->
            <div class="bg-white dark:bg-gray-800 shadow-md sm:rounded-xl p-4">
                <x-text-input wire:model.live.debounce.300ms="search" placeholder="Cari nama template atau path..." class="w-full"/>
            </div>

            <!-- Tabel Template -->
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-lg sm:rounded-2xl">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <thead class="bg-gray-50 dark:bg-gray-700/50">
                        <tr>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase">Nama Template</th>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase">Path View</th>
                            <th scope="col" class="relative px-6 py-3"><span class="sr-only">Aksi</span></th>
                        </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @forelse ($templates as $template)
                            <tr wire:key="{{ $template->id }}" class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-gray-100">{{ $template->name }}</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400 font-mono">{{ $template->path }}</td>
                                <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium space-x-2">
                                    <a href="{{ route('test-sertifikat-preview') }}?template={{ $template->path }}" target="_blank" class="text-gray-500 hover:text-indigo-600 dark:hover:text-indigo-400">Pratinjau</a>
                                    <button wire:click="openEditModal({{ $template->id }})" class="text-indigo-600 dark:text-indigo-400 hover:underline">Edit</button>
                                    <button wire:click="deleteTemplate({{ $template->id }})" wire:confirm="Anda yakin ingin menghapus template ini?" class="text-red-600 dark:text-red-400 hover:underline">Hapus</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-6 py-8 text-center text-sm text-gray-500 dark:text-gray-400">Tidak ada data template ditemukan.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if($templates->hasPages())
                    <div class="p-4 bg-gray-50 dark:bg-gray-700/50 border-t dark:border-gray-700">{{ $templates->links() }}</div>
                @endif
            </div>
        </div>
    </div>

    <!-- Modal Form Template -->
    <x-modal name="template-form-modal">
        <form wire:submit="save" class="p-6">
            <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">{{ $editingTemplate ? 'Edit Template Sertifikat' : 'Tambah Template Baru' }}</h2>
            <div class="mt-6 space-y-4">
                <div>
                    <x-input-label for="template_name" value="Nama Template" />
                    <x-text-input wire:model="form.name" id="template_name" class="mt-1 block w-full" type="text" />
                    <x-input-error :messages="$errors->get('form.name')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="template_path" value="Path ke File View Blade" />
                    <x-text-input wire:model="form.path" id="template_path" class="mt-1 block w-full font-mono" type="text" placeholder="contoh: sertifikat.template_standar" />
                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">Gunakan notasi titik. `sertifikat/template.blade.php` ditulis `sertifikat.template`.</p>
                    <x-input-error :messages="$errors->get('form.path')" class="mt-2" />
                </div>
            </div>
            <div class="mt-6 flex justify-end">
                <x-secondary-button type="button" x-on:click="$dispatch('close')">Batal</x-secondary-button>
                <x-primary-button class="ms-3">{{ $editingTemplate ? 'Perbarui' : 'Simpan' }}</x-primary-button>
            </div>
        </form>
    </x-modal>
</div>
