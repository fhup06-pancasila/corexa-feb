<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\WithPagination;
use Livewire\WithFileUploads;
use App\Models\User;
use App\Models\Prodi;
use Spatie\Permission\Models\Role;
use Livewire\Attributes\Url;
use App\Livewire\Forms\UserForm;
use App\Services\UserService;
use App\Exports\UsersTemplateExport;
use App\Livewire\Concerns\ReviewsImports;
use Maatwebsite\Excel\Facades\Excel;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;
    use WithFileUploads;
    use ReviewsImports;

    public UserForm $form;

    #[Url]
    public string $search = '';
    #[Url]
    public ?int $prodiFilter = null;
    #[Url]
    public string $roleFilter = '';

    public $prodis;
    public $roles;

    public ?User $editingUser = null;

    public $uploadedFile;

    public function mount(): void
    {
        $this->prodis = Prodi::orderBy('name')->get();
        $this->roles = Role::orderBy('name')->get();
    }

    public function with(): array
    {
        $users = User::query()
            ->with(['prodi', 'roles'])
            ->when($this->search, fn($query) =>
            $query->where('name', 'like', "%{$this->search}%")
                ->orWhere('identifier', 'like', "%{$this->search}%")
            )
            ->when($this->prodiFilter, fn($query) => $query->where('prodi_id', $this->prodiFilter))
            ->when($this->roleFilter, fn($query) => $query->whereHas('roles', fn($q) => $q->where('name', $this->roleFilter)))
            ->latest()
            ->paginate(10);

        return ['users' => $users];
    }

    // Modal Triggers using events
    public function openCreateModal(): void
    {
        $this->editingUser = null;
        $this->form->resetForm();
        $this->dispatch('open-modal', 'user-form-modal');
    }

    public function openEditModal(int $userId): void
    {
        $user = User::findOrFail($userId);
        $this->editingUser = $user;
        $this->form->setUser($user);
        $this->dispatch('open-modal', 'user-form-modal');
    }

    public function openImportModal(): void
    {
        $this->reset('uploadedFile', 'importResult', 'isPreview');
        $this->dispatch('open-modal', 'import-mahasiswa-modal');
    }

    // Form Actions
    public function save(): void
    {
        if ($this->editingUser) {
            $this->form->update();
            $this->dispatch('saved', message: 'Pengguna berhasil diperbarui.');
        } else {
            $this->form->store(app(UserService::class));
            $this->dispatch('saved', message: 'Pengguna berhasil ditambahkan.');
        }
        $this->dispatch('close-modal', 'user-form-modal');
    }

    public function previewImport(UserService $userService): void
    {
        $this->validate(['uploadedFile' => 'required|file|mimes:xlsx,xls,csv|max:10240']);
        $this->importResult = $userService->importStudents($this->uploadedFile, dryRun: true);
        $this->isPreview = true;
    }

    public function import(UserService $userService): void
    {
        $this->validate(['uploadedFile' => 'required|file|mimes:xlsx,xls,csv|max:10240']);
        $this->importResult = $userService->importStudents($this->uploadedFile);
        $this->isPreview = false;
        if ($this->importResult['success_count'] > 0 && $this->importResult['failed_count'] === 0) {
            $this->dispatch('saved', message: 'Semua mahasiswa berhasil diimpor.');
        }
    }

    public function downloadTemplate()
    {
        return Excel::download(new UsersTemplateExport, 'template-impor-mahasiswa.xlsx');
    }

    public function deleteUser(int $userId): void
    {
        $user = User::findOrFail($userId);
        if (auth()->id() === $user->id) {
            $this->dispatch('saved', message: 'Error: Anda tidak dapat menghapus akun Anda sendiri.');
            return;
        }
        $user->delete();
        $this->dispatch('saved', message: 'Pengguna berhasil dihapus.');
    }
}; ?>

<div>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            Manajemen Pengguna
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
                    <h3 class="text-3xl font-bold tracking-tight text-gray-900 dark:text-gray-100">Manajemen Pengguna</h3>
                    <p class="mt-1 text-lg text-gray-600 dark:text-gray-400">Kelola semua akun pengguna di sini.</p>
                </div>
                <div class="flex-shrink-0 flex items-center space-x-2">
                    <x-secondary-button wire:click="openImportModal">
                        <svg class="w-5 h-5 mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16.5V9.75m0 0l-3.75 3.75M12 9.75l3.75 3.75M3.75 18A2.25 2.25 0 006 20.25h12A2.25 2.25 0 0020.25 18v-2.25a2.25 2.25 0 00-2.25-2.25H6a2.25 2.25 0 00-2.25 2.25v2.25z" /></svg>
                        Impor Mahasiswa
                    </x-secondary-button>
                    <x-primary-button wire:click="openCreateModal">
                        <svg class="w-5 h-5 mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                        Tambah Pengguna
                    </x-primary-button>
                </div>
            </div>

            <!-- Filter -->
            <div class="bg-white dark:bg-gray-800 shadow-md sm:rounded-xl p-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <x-text-input wire:model.live.debounce.300ms="search" placeholder="Cari nama atau NPM/NIDN..." class="w-full"/>
                    <select wire:model.live="prodiFilter" class="border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md shadow-sm">
                        <option value="">Semua Program Studi</option>
                        @foreach($prodis as $prodi) <option value="{{ $prodi->id }}">{{ $prodi->name }}</option> @endforeach
                    </select>
                    <select wire:model.live="roleFilter" class="border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md shadow-sm">
                        <option value="">Semua Peran</option>
                        @foreach($roles as $role) <option value="{{ $role->name }}">{{ $role->name }}</option> @endforeach
                    </select>
                </div>
            </div>

            <!-- Tabel Pengguna -->
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-lg sm:rounded-2xl">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <thead class="bg-gray-50 dark:bg-gray-700/50">
                        <tr>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase">Nama</th>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase">Identifier</th>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase">Prodi</th>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase">Peran</th>
                            <th scope="col" class="relative px-6 py-3"><span class="sr-only">Aksi</span></th>
                        </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @forelse ($users as $user)
                            <tr wire:key="{{ $user->id }}" class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-gray-100">{{ $user->name }}</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">{{ $user->identifier }}</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">{{ $user->prodi->name ?? '-' }}</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">{{ $user->roles->first()->name ?? 'N/A' }}</td>
                                <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium space-x-2">
                                    <button wire:click="openEditModal({{ $user->id }})" class="text-indigo-600 dark:text-indigo-400 hover:underline">Edit</button>
                                    @if(auth()->id() !== $user->id)
                                        <button wire:click="deleteUser({{ $user->id }})" wire:confirm="Anda yakin ingin menghapus pengguna ini?" class="text-red-600 dark:text-red-400 hover:underline">Hapus</button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-6 py-8 text-center text-sm text-gray-500 dark:text-gray-400">Tidak ada pengguna ditemukan.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if($users->hasPages())
                    <div class="p-4 bg-gray-50 dark:bg-gray-700/50 border-t dark:border-gray-700">{{ $users->links() }}</div>
                @endif
            </div>
        </div>
    </div>

    <!-- Modal Form Pengguna -->
    <x-modal name="user-form-modal">
        <form wire:submit="save" class="p-6">
            <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">{{ $editingUser ? 'Edit Pengguna' : 'Tambah Pengguna Baru' }}</h2>
            <div class="mt-6 space-y-4">
                <div>
                    <x-input-label for="name" value="Nama Lengkap" />
                    <x-text-input wire:model="form.name" id="name" class="mt-1 block w-full" type="text" />
                    <x-input-error :messages="$errors->get('form.name')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="identifier" value="Identifier (NPM/NIDN/Username)" />
                    <x-text-input wire:model="form.identifier" id="identifier" class="mt-1 block w-full" type="text" />
                    <x-input-error :messages="$errors->get('form.identifier')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="email" value="Email (Opsional)" />
                    <x-text-input wire:model="form.email" id="email" class="mt-1 block w-full" type="email" />
                    <x-input-error :messages="$errors->get('form.email')" class="mt-2" />
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <x-input-label for="role_id" value="Peran" />
                        <select wire:model="form.role_id" id="role_id" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md shadow-sm">
                            <option value="">Pilih Peran</option>
                            @foreach($roles as $role) <option value="{{ $role->id }}">{{ $role->name }}</option> @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('form.role_id')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="prodi_id" value="Program Studi (Opsional)" />
                        <select wire:model="form.prodi_id" id="prodi_id" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md shadow-sm">
                            <option value="">Pilih Prodi</option>
                            @foreach($prodis as $prodi) <option value="{{ $prodi->id }}">{{ $prodi->name }}</option> @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('form.prodi_id')" class="mt-2" />
                    </div>
                </div>
                <div>
                    <x-input-label for="password" value="{{ $editingUser ? 'Password Baru (Kosongkan jika tidak diubah)' : 'Password' }}" />
                    <x-text-input wire:model="form.password" id="password" class="mt-1 block w-full" type="password" />
                    <x-input-error :messages="$errors->get('form.password')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="password_confirmation" value="Konfirmasi Password" />
                    <x-text-input wire:model="form.password_confirmation" id="password_confirmation" class="mt-1 block w-full" type="password" />
                </div>
            </div>
            <div class="mt-6 flex justify-end">
                <x-secondary-button type="button" x-on:click="$dispatch('close')">Batal</x-secondary-button>
                <x-primary-button class="ms-3">{{ $editingUser ? 'Perbarui' : 'Simpan' }}</x-primary-button>
            </div>
        </form>
    </x-modal>

    <!-- Modal Impor Mahasiswa -->
    <x-modal name="import-mahasiswa-modal">
        <form wire:submit="previewImport" class="p-6">
            <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">Impor Data Mahasiswa</h2>
            <div class="mt-4 space-y-4">
                <p class="text-sm text-gray-600 dark:text-gray-400">Unggah file .xlsx, .xls, atau .csv sesuai template. Isi data mahasiswa pada sheet pertama (nama, NPM, prodi, email opsional, password minimal 8 karakter); sheet "Petunjuk Pengisian" berisi aturan kolom dan daftar prodi, dan tidak ikut diimpor. Isi NPM sebagai teks agar angka nol di depan tidak hilang.</p>
                <div>
                    <x-secondary-button type="button" wire:click="downloadTemplate">
                        <svg class="w-5 h-5 mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                        Unduh Template
                    </x-secondary-button>
                </div>
                <div>
                    <x-input-label for="file_upload" value="Pilih File Excel" />
                    <input type="file" wire:model="uploadedFile" id="file_upload" class="mt-1 block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100"/>
                    <x-input-error :messages="$errors->get('uploadedFile')" class="mt-2" />
                </div>
            </div>
            @if($importResult)
                <x-import-result :result="$importResult" :is-preview="$isPreview" />
            @endif
            <div class="mt-6 flex justify-end">
                <x-secondary-button type="button" x-on:click="$dispatch('close')">Tutup</x-secondary-button>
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

