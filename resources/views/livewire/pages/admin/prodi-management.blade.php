<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\WithPagination;
use App\Models\Prodi;
use Livewire\Attributes\Url;
use App\Livewire\Forms\ProdiForm;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    public ProdiForm $form;

    #[Url]
    public string $search = '';

    public ?Prodi $editingProdi = null;

    public function with(): array
    {
        $prodis = Prodi::query()
            ->when($this->search, fn($query) =>
            $query->where('name', 'like', "%{$this->search}%")
                ->orWhere('faculty', 'like', "%{$this->search}%")
            )
            ->latest()
            ->paginate(10);

        return ['prodis' => $prodis];
    }

    // Modal Triggers
    public function openCreateModal(): void
    {
        $this->editingProdi = null;
        $this->form->resetForm();
        $this->dispatch('open-modal', 'prodi-form-modal');
    }

    public function openEditModal(Prodi $prodi): void
    {
        $this->editingProdi = $prodi;
        $this->form->setProdi($prodi);
        $this->dispatch('open-modal', 'prodi-form-modal');
    }

    // Form Actions
    public function save(): void
    {
        if ($this->editingProdi) {
            $this->form->update();
            $this->dispatch('saved', message: 'Program Studi berhasil diperbarui.');
        } else {
            $this->form->store();
            $this->dispatch('saved', message: 'Program Studi berhasil ditambahkan.');
        }
        $this->dispatch('close-modal', 'prodi-form-modal');
    }

    public function deleteProdi(Prodi $prodi): void
    {
        // Pencegahan: jangan hapus prodi jika masih ada user terdaftar
        if ($prodi->users()->exists()) {
            $this->dispatch('saved', message: 'Error: Prodi tidak dapat dihapus karena masih memiliki pengguna.');
            return;
        }
        $prodi->delete();
        $this->dispatch('saved', message: 'Program Studi berhasil dihapus.');
    }
}; ?>

<div>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            Manajemen Program Studi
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
                    <h3 class="text-3xl font-bold tracking-tight text-gray-900 dark:text-gray-100">Manajemen Prodi</h3>
                    <p class="mt-1 text-lg text-gray-600 dark:text-gray-400">Kelola data master Program Studi di sini.</p>
                </div>
                <div class="flex-shrink-0">
                    <x-primary-button wire:click="openCreateModal">
                        <svg class="w-5 h-5 mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                        Tambah Prodi Baru
                    </x-primary-button>
                </div>
            </div>

            <!-- Filter -->
            <div class="bg-white dark:bg-gray-800 shadow-md sm:rounded-xl p-4">
                <x-text-input wire:model.live.debounce.300ms="search" placeholder="Cari nama prodi atau fakultas..." class="w-full"/>
            </div>

            <!-- Tabel Prodi -->
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-lg sm:rounded-2xl">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <thead class="bg-gray-50 dark:bg-gray-700/50">
                        <tr>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase">Nama Program Studi</th>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase">Fakultas</th>
                            <th scope="col" class="relative px-6 py-3"><span class="sr-only">Aksi</span></th>
                        </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @forelse ($prodis as $prodi)
                            <tr wire:key="{{ $prodi->id }}" class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-gray-100">{{ $prodi->name }}</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">{{ $prodi->faculty }}</td>
                                <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium space-x-2">
                                    <button wire:click="openEditModal({{ $prodi->id }})" class="text-indigo-600 dark:text-indigo-400 hover:underline">Edit</button>
                                    <button wire:click="deleteProdi({{ $prodi->id }})" wire:confirm="Anda yakin ingin menghapus prodi ini?" class="text-red-600 dark:text-red-400 hover:underline">Hapus</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-6 py-8 text-center text-sm text-gray-500 dark:text-gray-400">Tidak ada data program studi ditemukan.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if($prodis->hasPages())
                    <div class="p-4 bg-gray-50 dark:bg-gray-700/50 border-t dark:border-gray-700">{{ $prodis->links() }}</div>
                @endif
            </div>
        </div>
    </div>

    <!-- Modal Form Prodi -->
    <x-modal name="prodi-form-modal">
        <form wire:submit="save" class="p-6">
            <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">{{ $editingProdi ? 'Edit Program Studi' : 'Tambah Program Studi Baru' }}</h2>
            <div class="mt-6 space-y-4">
                <div>
                    <x-input-label for="prodi_name" value="Nama Program Studi" />
                    <x-text-input wire:model="form.name" id="prodi_name" class="mt-1 block w-full" type="text" />
                    <x-input-error :messages="$errors->get('form.name')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="faculty" value="Nama Fakultas" />
                    <x-text-input wire:model="form.faculty" id="faculty" class="mt-1 block w-full" type="text" />
                    <x-input-error :messages="$errors->get('form.faculty')" class="mt-2" />
                </div>
            </div>
            <div class="mt-6 flex justify-end">
                <x-secondary-button type="button" x-on:click="$dispatch('close')">Batal</x-secondary-button>
                <x-primary-button class="ms-3">{{ $editingProdi ? 'Perbarui' : 'Simpan' }}</x-primary-button>
            </div>
        </form>
    </x-modal>
</div>
