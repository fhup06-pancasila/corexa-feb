<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">Backup Database</h2>
    </x-slot>

    <div class="max-w-3xl mx-auto bg-white dark:bg-gray-800 rounded-xl shadow p-6 sm:p-8">
        <h3 class="text-xl font-semibold text-gray-900 dark:text-gray-100">Unduh backup database COREXA</h3>
        <p class="mt-3 text-sm leading-6 text-gray-600 dark:text-gray-300">
            Sistem akan membuat file ZIP berisi dump SQL database saat ini. Arsip mencakup data peserta,
            soal, jawaban, dan hasil ujian. Simpan file di lokasi yang aman dan batasi aksesnya.
        </p>

        @if (session('backup_error'))
            <div class="mt-5 rounded-lg bg-red-50 p-4 text-sm text-red-800 dark:bg-red-900/30 dark:text-red-200" role="alert">
                {{ session('backup_error') }}
            </div>
        @endif

        <form method="POST" action="{{ route('admin.database-backup.download') }}" class="mt-6">
            @csrf
            <x-primary-button type="submit">Buat dan Unduh ZIP</x-primary-button>
        </form>
        <p class="mt-4 text-xs text-gray-500 dark:text-gray-400">
            Backup dibuat saat tombol ditekan. Untuk data yang sedang berubah, gunakan hasil ini sesuai prosedur pemulihan database.
        </p>
    </div>
</x-app-layout>
