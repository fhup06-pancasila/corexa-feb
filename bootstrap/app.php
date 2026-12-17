<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [\App\Http\Middleware\AssignRequestId::class]);
        $middleware->alias([
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Permintaan Livewire (AJAX) dari sesi yang sudah berakhir dibalas 401, bukan redirect ke /login.
        // Redirect diam-diam membuat Livewire memindahkan halaman ujian tanpa peringatan; dengan 401
        // halaman dapat mengamankan jawaban yang tertunda dan memberi tahu mahasiswa (lihat resources/js/app.js).
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->hasHeader('X-Livewire')) {
                return response()->json(['message' => 'Sesi login Anda telah berakhir.'], 401);
            }
        });
    })->create();
