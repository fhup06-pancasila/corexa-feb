<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\Attributes\Rule;

new #[Layout('layouts.guest')] class extends Component
{
    #[Rule('required|string')]
    public string $identifier = '';

    #[Rule('required|string|min:5')]
    public string $password = '';

    #[Rule('boolean')]
    public bool $remember = false;

    public function login(): void
    {
        $this->validate();

        $throttleKey = strtolower($this->identifier) . '|' . request()->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            throw ValidationException::withMessages([
                'identifier' => __('Terlalu banyak percobaan. Coba lagi dalam :seconds detik.', [
                    'seconds' => RateLimiter::availableIn($throttleKey),
                ]),
            ]);
        }

        $credentials = ['password' => $this->password];
        if (filter_var($this->identifier, FILTER_VALIDATE_EMAIL)) {
            $credentials['email'] = $this->identifier;
        } else {
            $credentials['identifier'] = $this->identifier;
        }

        if (!Auth::attempt($credentials, $this->remember)) {
            RateLimiter::hit($throttleKey);
            throw ValidationException::withMessages([
                'identifier' => __('Username / password salah.'),
            ]);
        }

        RateLimiter::clear($throttleKey);
        Session::regenerate();

        $this->dispatch('notify', type: 'success', message: 'Login berhasil! Selamat datang 👋');
        $this->redirectIntended(route('dashboard', absolute: false), navigate: true);
    }
};
?>

<!-- =========================== -->
<!-- ====== LOGIN VIEW ========= -->
<!-- =========================== -->
<div x-data="{ showPassword: false, capsLock: false }"
     class="min-h-screen grid lg:grid-cols-2"
     style="background-color: #f7f9fc; color-scheme: light;">

    <!-- PANEL KIRI: BRANDING (desktop) -->
    <aside class="relative hidden lg:flex flex-col justify-between overflow-hidden p-12 text-white" style="background-color: #142b50;">
        <!-- Ornamen latar -->
        <div class="pointer-events-none absolute -right-32 -top-24 h-96 w-96 rounded-full border border-white/10"></div>
        <div class="pointer-events-none absolute -right-20 -top-12 h-72 w-72 rounded-full border border-white/10"></div>

        <!-- Brand -->
        <div class="relative flex items-center gap-3">
            <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-white/95 p-1.5 shadow-lg">
                <img src="{{ asset('images/logo-up.png') }}" alt="Logo" class="h-full w-auto object-contain">
            </div>
            <div>
                <p class="text-lg font-bold tracking-tight">{{ config('app.name', 'CorExa') }}</p>
                <p class="text-xs text-slate-200/80">Computer Assisted Test</p>
            </div>
        </div>

        <!-- Headline + fitur -->
        <div class="relative max-w-lg motion-safe:animate-fade-up">
            <span class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-medium ring-1 ring-inset ring-white/20 backdrop-blur">
                <span class="h-2 w-2 rounded-full" style="background-color: #f4c767;"></span>
                Sistem Ujian Komprehensif
            </span>
            <h2 class="mt-6 text-4xl xl:text-5xl font-extrabold leading-tight tracking-tight">
                Ujian lebih mudah,<br>
                <span style="color: #f4c767;">hasil lebih cepat.</span>
            </h2>
            <p class="mt-4 text-slate-200 leading-relaxed">
                Platform ujian berbasis komputer untuk mahasiswa dan dosen — kerjakan ujian, pantau hasil, dan unduh sertifikat dalam satu tempat.
            </p>

            <ul class="mt-8 space-y-4">
                @foreach ([
                    ['Ujian aman & terjadwal', 'Sesi ujian terkontrol dengan pengawasan real-time.', 'M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z'],
                    ['Hasil instan', 'Nilai langsung keluar setelah ujian selesai.', 'M3.75 13.5l10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75z'],
                    ['Sertifikat digital', 'Unduh sertifikat kelulusan kapan saja.', 'M16.5 18.75h-9m9 0a3 3 0 0 1 3 3h-15a3 3 0 0 1 3-3m9 0v-3.375c0-.621-.503-1.125-1.125-1.125h-.871M7.5 18.75v-3.375c0-.621.504-1.125 1.125-1.125h.872m5.007 0H9.497m5.007 0a7.454 7.454 0 0 1-.982-3.172M9.497 14.25a7.454 7.454 0 0 0 .981-3.172M5.25 4.236c-.982.143-1.954.317-2.916.52A6.003 6.003 0 0 0 7.73 9.728M5.25 4.236V4.5c0 2.108.966 3.99 2.48 5.228M5.25 4.236V2.721C7.456 2.41 9.71 2.25 12 2.25c2.291 0 4.545.16 6.75.47v1.516M7.73 9.728a6.726 6.726 0 0 0 2.748 1.35m8.272-6.842V4.5c0 2.108-.966 3.99-2.48 5.228m2.48-5.492a46.32 46.32 0 0 1 2.916.52 6.003 6.003 0 0 1-5.395 4.972m0 0a6.726 6.726 0 0 1-2.749 1.35m0 0a6.772 6.772 0 0 1-3.044 0'],
                ] as [$title, $desc, $icon])
                    <li class="flex items-start gap-4">
                        <div class="flex h-10 w-10 flex-none items-center justify-center rounded-lg bg-white/10 ring-1 ring-inset ring-white/20">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}" />
                            </svg>
                        </div>
                        <div>
                            <p class="font-semibold">{{ $title }}</p>
                            <p class="text-sm text-slate-200/80">{{ $desc }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>

        <!-- Kartu dekoratif -->
        <div class="relative flex items-end justify-between gap-6">
            <p class="text-sm text-slate-200/70">
                © {{ date('Y') }} {{ config('app.name', 'CorExa') }}. Semua hak cipta dilindungi.
            </p>
            <div class="hidden xl:block w-56 rounded-2xl bg-white/10 p-4 ring-1 ring-inset ring-white/20 backdrop-blur-md shadow-2xl motion-safe:animate-float">
                <div class="flex items-center justify-between text-xs text-slate-200/80">
                    <span>Skor Ujian</span>
                    <span class="rounded-full bg-emerald-400/20 px-2 py-0.5 font-semibold text-emerald-200">Lulus</span>
                </div>
                <p class="mt-2 text-3xl font-extrabold">92<span class="text-base font-medium text-slate-200/70">/100</span></p>
                <div class="mt-3 h-2 w-full overflow-hidden rounded-full bg-white/15">
                    <div class="h-full w-[92%] rounded-full bg-gradient-to-r from-emerald-300 to-sky-300"></div>
                </div>
            </div>
        </div>
    </aside>

    <!-- PANEL KANAN: FORM -->
    <main class="relative flex items-center justify-center px-5 py-12 sm:px-8">
        <!-- Ornamen latar (mobile) -->
        <div class="pointer-events-none absolute inset-x-0 top-0 h-72 bg-gradient-to-b from-slate-100 to-transparent lg:hidden"></div>

        <div class="relative w-full max-w-md motion-safe:animate-fade-up">
            <!-- Logo (mobile) -->
            <div class="mb-8 flex flex-col items-center text-center lg:hidden">
                <img src="{{ asset('images/logo-up.png') }}" alt="Logo" class="h-20 w-auto drop-shadow-lg">
                <p class="mt-3 text-sm font-semibold" style="color: #142b50;">{{ config('app.name', 'CorExa') }} · Sistem Ujian CAT</p>
            </div>

            <div class="rounded-3xl bg-white/90 p-8 shadow-xl shadow-slate-500/5 ring-1 ring-gray-200/70 backdrop-blur sm:p-10 lg:bg-transparent lg:p-0 lg:shadow-none lg:ring-0 lg:backdrop-blur-none">
                <div class="mb-8">
                    <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-gray-900">
                        Selamat datang kembali 👋
                    </h1>
                    <p class="mt-2 text-sm text-gray-500">
                        Masuk dengan akun Anda untuk melanjutkan ke sistem ujian.
                    </p>
                </div>

                <x-auth-session-status class="mb-4" :status="session('status')" />

                <form wire:submit="login" class="space-y-5">
                    <!-- IDENTIFIER -->
                    <div>
                        <label for="identifier" class="mb-1.5 block text-sm font-medium text-gray-700">
                            NPM / NIDN / Username
                        </label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-400">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                                </svg>
                            </span>
                            <input
                                wire:model="identifier"
                                id="identifier"
                                type="text"
                                placeholder="Masukkan NPM, NIDN, atau username"
                                autocomplete="username"
                                required autofocus
                                @class([
                                    'block w-full rounded-xl bg-white py-3 pl-11 pr-4 text-gray-900 placeholder:text-gray-400 shadow-sm transition focus:ring-4',
                                    'border-red-400 focus:border-red-500 focus:ring-red-500/15' => $errors->has('identifier'),
                                    'border-gray-300 focus:border-indigo-500 focus:ring-indigo-500/15' => ! $errors->has('identifier'),
                                ])
                            />
                        </div>
                        <x-input-error :messages="$errors->get('identifier')" class="mt-2" />
                    </div>

                    <!-- PASSWORD -->
                    <div>
                        <div class="mb-1.5 flex items-center justify-between">
                            <label for="password" class="block text-sm font-medium text-gray-700">Password</label>
                            @if (Route::has('password.request'))
                                <a href="{{ route('password.request') }}" wire:navigate
                                   class="text-sm font-medium text-indigo-600 hover:text-indigo-500">
                                    Lupa password?
                                </a>
                            @endif
                        </div>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-400">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
                                </svg>
                            </span>
                            <input
                                wire:model="password"
                                id="password"
                                x-bind:type="showPassword ? 'text' : 'password'"
                                type="password"
                                placeholder="••••••••"
                                autocomplete="current-password"
                                required
                                x-on:keyup="capsLock = $event.getModifierState && $event.getModifierState('CapsLock')"
                                @class([
                                    'block w-full rounded-xl bg-white py-3 pl-11 pr-12 text-gray-900 placeholder:text-gray-400 shadow-sm transition focus:ring-4',
                                    'border-red-400 focus:border-red-500 focus:ring-red-500/15' => $errors->has('password'),
                                    'border-gray-300 focus:border-indigo-500 focus:ring-indigo-500/15' => ! $errors->has('password'),
                                ])
                            />
                            <button type="button" x-on:click="showPassword = !showPassword" tabindex="-1"
                                    x-bind:aria-label="showPassword ? 'Sembunyikan password' : 'Tampilkan password'"
                                    class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-gray-400 transition hover:text-indigo-600">
                                <svg x-show="!showPassword" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                </svg>
                                <svg x-show="showPassword" x-cloak class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88" />
                                </svg>
                            </button>
                        </div>
                        <p x-show="capsLock" x-cloak class="mt-2 flex items-center gap-1.5 text-xs font-medium text-amber-600">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
                            </svg>
                            Caps Lock aktif
                        </p>
                        <x-input-error :messages="$errors->get('password')" class="mt-2" />
                    </div>

                    <!-- REMEMBER ME -->
                    <label for="remember" class="inline-flex cursor-pointer items-center gap-2.5 select-none">
                        <input wire:model="remember" id="remember" type="checkbox"
                               class="h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        <span class="text-sm text-gray-600">Ingat saya</span>
                    </label>

                    <!-- BUTTON -->
                    <button type="submit" wire:loading.attr="disabled" wire:target="login"
                            class="group relative flex w-full items-center justify-center gap-2 overflow-hidden rounded-xl px-4 py-3.5 text-sm font-semibold text-white shadow-lg shadow-slate-500/20 transition-all duration-300 hover:shadow-xl hover:brightness-110 focus:outline-none focus:ring-4 focus:ring-blue-900/20 active:scale-[.99] disabled:cursor-wait disabled:opacity-80"
                            style="background-color: #142b50;">
                        <span wire:loading.remove wire:target="login" class="flex items-center gap-2">
                            Masuk Sekarang
                            <svg class="h-4 w-4 transition-transform duration-300 group-hover:translate-x-1" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                            </svg>
                        </span>
                        <span wire:loading.flex wire:target="login" class="items-center gap-2">
                            <svg class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4z"></path>
                            </svg>
                            Memproses...
                        </span>
                    </button>
                </form>

                <!-- INFO -->
                <div class="mt-8 flex gap-3 rounded-xl border border-indigo-100 bg-indigo-50/70 p-4 text-sm text-indigo-900">
                    <svg class="h-5 w-5 flex-none text-indigo-500" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" />
                    </svg>
                    <p>Mahasiswa masuk dengan <strong>NPM</strong>, dosen dengan <strong>NIDN</strong>. Hubungi admin jika belum memiliki akun.</p>
                </div>
            </div>

            <p class="mt-8 text-center text-xs text-gray-400 lg:hidden">
                © {{ date('Y') }} {{ config('app.name', 'CorExa') }}. Semua hak cipta dilindungi.
            </p>
        </div>
    </main>
</div>
