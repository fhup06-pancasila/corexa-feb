<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Memberi setiap permintaan satu ID. ID ikut tercatat di log (melalui Context), di riwayat
 * attempt, dan di header respons sehingga satu insiden dapat dicocokkan dari ketiganya.
 * ID dari klien tidak dipakai agar riwayat tidak dapat dipalsukan.
 */
class AssignRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = (string) Str::uuid();
        Context::add('request_id', $requestId);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $requestId);

        return $response;
    }
}
