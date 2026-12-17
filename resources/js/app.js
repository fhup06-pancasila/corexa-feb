import './bootstrap';

// Sesi login berakhir (401) atau token CSRF kedaluwarsa (419) saat permintaan Livewire.
// Halaman yang perlu menangani sendiri (misalnya halaman ujian) mendengarkan event
// "corexa:session-expired" dan memanggil preventDefault(); halaman lain cukup dimuat ulang,
// sehingga middleware auth mengarahkan ke login dan mengingat URL tujuan untuk kembali.
document.addEventListener('livewire:init', () => {
    window.Livewire.hook('request', ({ fail }) => {
        fail(({ status, preventDefault }) => {
            if (status !== 401 && status !== 419) return;
            preventDefault();

            const event = new CustomEvent('corexa:session-expired', { cancelable: true, detail: { status } });
            if (window.dispatchEvent(event)) {
                window.location.reload();
            }
        });
    });
});
