<?php

// Akun dibuat Admin melalui Manajemen Pengguna; pendaftaran mandiri sengaja dinonaktifkan di routes/auth.php.
test('pendaftaran mandiri tidak tersedia', function () {
    $this->get('/register')->assertNotFound();
});
