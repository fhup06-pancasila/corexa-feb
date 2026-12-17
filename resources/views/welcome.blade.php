<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#142b50">
    <meta name="description" content="CorExa, platform ujian komprehensif Fakultas Ekonomi dan Bisnis Universitas Pancasila.">
    <title>CorExa — Ujian Komprehensif FEB Universitas Pancasila</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700,800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        :root { color-scheme: light; --navy: #142b50; --ink: #172b45; --muted: #617089; --gold: #f4c767; }
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body { margin: 0; background: #f7f9fc; color: var(--ink); font-family: 'Plus Jakarta Sans', sans-serif; -webkit-font-smoothing: antialiased; }
        a { text-decoration: none; }
        .container { width: min(1180px, calc(100% - 48px)); margin-inline: auto; }
        .site-header { display: flex; align-items: center; justify-content: space-between; min-height: 104px; gap: 24px; }
        .brand { display: inline-flex; align-items: center; gap: 14px; color: var(--ink); }
        .brand img { width: 56px; height: 62px; object-fit: contain; }
        .brand strong { display: block; font-size: 20px; line-height: 1.2; letter-spacing: -.04em; }
        .brand small { display: block; margin-top: 5px; color: var(--muted); font-size: 11px; font-weight: 600; line-height: 1.35; }
        .header-actions { display: flex; align-items: center; gap: 28px; }
        .header-link { color: #43546e; font-size: 13px; font-weight: 700; }
        .header-link:hover { color: var(--navy); }
        .header-button, .primary-button { display: inline-flex; align-items: center; justify-content: center; font-size: 13px; font-weight: 800; transition: background .2s ease, transform .2s ease; }
        .header-button { min-height: 42px; padding: 0 20px; border-radius: 11px; background: var(--navy); color: #fff; }
        .header-button:hover { background: #234576; transform: translateY(-2px); }
        .hero { position: relative; display: grid; grid-template-columns: minmax(0, 1.05fr) minmax(330px, .95fr); align-items: center; gap: 52px; min-height: 540px; overflow: hidden; border-radius: 28px; background: var(--navy); padding: 72px 74px; isolation: isolate; }
        .hero::before { content: ''; position: absolute; z-index: -1; width: 700px; height: 700px; right: -240px; top: -315px; border: 1px solid rgba(255,255,255,.12); border-radius: 50%; box-shadow: 0 0 0 95px rgba(255,255,255,.025), 0 0 0 190px rgba(255,255,255,.018); }
        .eyebrow { display: inline-flex; align-items: center; gap: 9px; color: #f4cf84; font-size: 11px; font-weight: 800; letter-spacing: .16em; text-transform: uppercase; }
        .eyebrow::before { content: ''; width: 7px; height: 7px; border-radius: 50%; background: var(--gold); }
        .hero h1 { max-width: 590px; margin: 22px 0 20px; color: #fff; font-size: clamp(40px, 4.5vw, 64px); font-weight: 800; letter-spacing: -.065em; line-height: 1.12; }
        .hero h1 span { color: var(--gold); }
        .hero-copy { max-width: 490px; margin: 0; color: #c9d6e8; font-size: 15px; line-height: 1.85; }
        .hero-actions { display: flex; align-items: center; flex-wrap: wrap; gap: 24px; margin-top: 35px; }
        .primary-button { gap: 13px; min-height: 52px; padding: 0 23px; border-radius: 12px; background: var(--gold); color: #1d3150; box-shadow: 0 8px 22px rgba(9,19,39,.14); }
        .primary-button:hover { background: #ffda86; transform: translateY(-2px); }
        .primary-button svg { width: 17px; height: 17px; }
        .text-button { color: #f4f7fc; font-size: 13px; font-weight: 700; border-bottom: 1px solid rgba(255,255,255,.5); padding-bottom: 4px; }
        .text-button:hover { border-color: #fff; }
        .journey-card { width: 100%; max-width: 408px; justify-self: end; border: 1px solid rgba(255,255,255,.55); border-radius: 19px; background: #fff; padding: 26px 29px 28px; box-shadow: 0 28px 55px rgba(6,17,40,.2); }
        .card-top { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
        .card-kicker { color: #8995a7; font-size: 10px; font-weight: 800; letter-spacing: .13em; text-transform: uppercase; }
        .card-mark { width: 36px; height: 36px; display: grid; place-items: center; border-radius: 11px; background: #edf2f8; color: var(--navy); }
        .card-mark svg { width: 19px; height: 19px; }
        .journey-card h2 { margin: 8px 0 6px; font-size: 21px; font-weight: 800; letter-spacing: -.04em; }
        .card-intro { margin: 0; color: var(--muted); font-size: 12px; line-height: 1.7; }
        .step-list { margin: 24px 0 0; padding: 0; list-style: none; }
        .step-list li { display: flex; align-items: flex-start; gap: 15px; padding: 15px 0; border-top: 1px solid #e9eef4; }
        .step-number { flex: 0 0 31px; width: 31px; height: 31px; display: grid; place-items: center; border-radius: 9px; background: #eff4fa; color: #31527b; font-size: 11px; font-weight: 800; }
        .step-list strong { display: block; margin: 1px 0 4px; font-size: 12px; font-weight: 800; }
        .step-list p { margin: 0; color: var(--muted); font-size: 11px; line-height: 1.5; }
        .overview { display: grid; grid-template-columns: 1.1fr 1fr 1fr; gap: 36px; padding: 38px 10px 36px; }
        .overview-title { font-size: 16px; font-weight: 800; letter-spacing: -.035em; line-height: 1.5; }
        .overview-item { border-left: 1px solid #dbe3ed; padding-left: 25px; }
        .overview-item strong { display: block; margin-bottom: 6px; font-size: 12px; font-weight: 800; }
        .overview-item p { margin: 0; color: var(--muted); font-size: 11px; line-height: 1.7; }
        .site-footer { display: flex; justify-content: space-between; gap: 16px; border-top: 1px solid #e3e9f0; padding: 22px 0 30px; color: #7b889b; font-size: 11px; }
        a:focus-visible { outline: 3px solid #e5ac3e; outline-offset: 4px; }
        @media (max-width: 850px) {
            .hero { grid-template-columns: 1fr; gap: 44px; padding: 58px; }
            .journey-card { justify-self: start; max-width: 460px; }
        }
        @media (max-width: 600px) {
            .container { width: min(100% - 28px, 1180px); }
            .site-header { min-height: 82px; }
            .brand { gap: 8px; }
            .brand img { width: 43px; height: 48px; }
            .brand strong { font-size: 17px; }
            .brand small, .header-link { display: none; }
            .header-actions { gap: 0; }
            .header-button { min-height: 38px; padding: 0 14px; font-size: 12px; }
            .hero { gap: 38px; min-height: 0; border-radius: 20px; padding: 48px 25px 27px; }
            .hero::before { right: -450px; }
            .hero h1 { margin-top: 18px; font-size: clamp(37px, 10vw, 50px); }
            .hero-copy { font-size: 13px; line-height: 1.8; }
            .hero-actions { gap: 19px; margin-top: 29px; }
            .journey-card { padding: 22px; }
            .overview { grid-template-columns: 1fr; gap: 18px; padding: 30px 8px; }
            .overview-item { padding-left: 16px; }
            .site-footer { flex-direction: column; gap: 6px; padding-top: 18px; }
        }
        @media (prefers-reduced-motion: reduce) {
            html { scroll-behavior: auto; }
            *, *::before, *::after { transition-duration: .01ms !important; }
        }
    </style>
</head>
<body>
    <header class="site-header container">
        <a class="brand" href="{{ url('/') }}" aria-label="CorExa, halaman utama">
            <img src="{{ asset('images/logo-up.png') }}" alt="Logo Universitas Pancasila">
            <span><strong>CorExa</strong><small>FEB Universitas Pancasila</small></span>
        </a>
        <nav class="header-actions" aria-label="Navigasi utama">
            <a class="header-link" href="#cara-kerja">Cara kerja</a>
            @auth
                <a class="header-button" href="{{ route('dashboard') }}">Dashboard</a>
            @else
                <a class="header-button" href="{{ route('login') }}">Masuk</a>
            @endauth
        </nav>
    </header>

    <main class="container">
        <section class="hero" aria-labelledby="hero-title">
            <div>
                <span class="eyebrow">Platform ujian digital</span>
                <h1 id="hero-title">Ujian komprehensif, <span>lebih terarah.</span></h1>
                <p class="hero-copy">CorExa adalah ruang ujian digital Fakultas Ekonomi dan Bisnis Universitas Pancasila. Akses ujian, kerjakan soal, dan lihat hasil melalui satu tempat.</p>
                <div class="hero-actions">
                    @auth
                        <a class="primary-button" href="{{ route('dashboard') }}">
                            Buka Dashboard
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>
                        </a>
                    @else
                        <a class="primary-button" href="{{ route('login') }}">
                            Mulai dengan Masuk
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>
                        </a>
                    @endauth
                    <a class="text-button" href="#cara-kerja">Lihat cara kerja</a>
                </div>
            </div>

            <div class="journey-card" id="cara-kerja">
                <div class="card-top">
                    <span class="card-kicker">Alur di CorExa</span>
                    <span class="card-mark" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/></svg>
                    </span>
                </div>
                <h2>Mulai dengan mudah</h2>
                <p class="card-intro">Semua tahap penting tersedia dalam alur yang sederhana.</p>
                <ol class="step-list">
                    <li><span class="step-number">01</span><div><strong>Masuk ke akun</strong><p>Gunakan akun yang telah terdaftar.</p></div></li>
                    <li><span class="step-number">02</span><div><strong>Kerjakan ujian</strong><p>Pilih ujian yang tersedia dan jawab soal.</p></div></li>
                    <li><span class="step-number">03</span><div><strong>Lihat hasil</strong><p>Pantau hasil setelah ujian selesai.</p></div></li>
                </ol>
            </div>
        </section>

        <section class="overview" aria-label="Tentang CorExa">
            <div class="overview-title">Dirancang untuk pengalaman ujian yang jelas dan nyaman.</div>
            <div class="overview-item"><strong>Fokus saat mengerjakan</strong><p>Informasi penting ditampilkan dalam alur yang mudah diikuti.</p></div>
            <div class="overview-item"><strong>Hasil dalam satu tempat</strong><p>Akses kembali hasil ujian dari akun Anda.</p></div>
        </section>
    </main>

    <footer class="site-footer container">
        <span>&copy; {{ date('Y') }} Fakultas Ekonomi dan Bisnis Universitas Pancasila</span>
        <span>CorExa &middot; Sistem Ujian Komprehensif</span>
    </footer>
</body>
</html>
