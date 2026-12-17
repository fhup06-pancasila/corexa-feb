@props(['result', 'isPreview' => false])

@php
    $failed = (int) ($result['failed_count'] ?? 0);
    $duplicates = (int) ($result['duplicate_count'] ?? 0);
    $notes = array_merge($result['errors'] ?? [], $result['duplicates'] ?? []);
    $tone = $failed > 0
        ? 'bg-red-50 text-red-800 dark:bg-red-900/50 dark:text-red-200'
        : ($duplicates > 0
            ? 'bg-amber-50 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200'
            : 'bg-green-50 text-green-800 dark:bg-green-900/50 dark:text-green-200');
@endphp

<div {{ $attributes->merge(['class' => "mt-4 p-4 rounded-md text-sm {$tone}"]) }} role="status">
    <h4 class="font-bold">{{ $isPreview ? 'Hasil pemeriksaan (belum ada data yang disimpan)' : 'Hasil impor' }}</h4>
    <p>{{ $isPreview ? 'Siap diimpor' : 'Berhasil' }}: {{ $result['success_count'] ?? 0 }}</p>
    <p>{{ $isPreview ? 'Tidak valid' : 'Gagal' }}: {{ $failed }}</p>
    @isset($result['duplicate_count'])
        <p>Sudah ada (duplikat): {{ $duplicates }}</p>
    @endisset

    @if($notes)
        <ul class="list-disc list-inside mt-2">
            @foreach(array_slice($notes, 0, 5) as $note)
                <li>{{ $note }}</li>
            @endforeach
        </ul>
        @if(count($notes) > 5)
            <p class="mt-1">dan {{ count($notes) - 5 }} catatan lainnya.</p>
        @endif
        <button type="button" wire:click="downloadImportReport" class="mt-2 underline font-semibold">Unduh laporan lengkap (CSV)</button>
    @endif
</div>
