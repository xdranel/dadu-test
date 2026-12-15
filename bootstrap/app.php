<?php

use App\Http\Middleware\UseIndonesianForAcademicServices;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role'                   => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission'             => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission'     => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
            'cek.visibilitas'        => \App\Http\Middleware\CekVisibilitasDokumen::class,
            'password.changed'       => \App\Http\Middleware\EnsurePasswordIsChanged::class,
            'public_document.access' => \App\Http\Middleware\EnsurePublicDocumentAccess::class,
        ]);
        $middleware->web([
            HandleCors::class,
            TrustProxies::class,
            UseIndonesianForAcademicServices::class,
            \App\Http\Middleware\ApplyActiveRole::class,
            \App\Http\Middleware\CacheUserPermissions::class,
            \App\Http\Middleware\CanonicalPublicIdUrl::class,
        ]);
         // Trust proxy headers (X-Forwarded-Proto, etc.) so Livewire signed upload URLs match request URL
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->dontFlash(['preview_token']);

        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) {
            if (! UseIndonesianForAcademicServices::appliesTo($request)) {
                return null;
            }

            $status = $exception->getStatusCode();
            $labels = [
                403 => 'Anda tidak memiliki izin untuk membuka halaman atau melakukan tindakan ini.',
                404 => 'Halaman atau berkas yang diminta tidak ditemukan.',
                409 => 'Data sudah berubah. Muat ulang halaman lalu coba kembali.',
                413 => 'Ukuran unggahan melebihi batas yang diizinkan.',
                419 => 'Sesi berakhir. Muat ulang halaman lalu coba kembali.',
                422 => 'Isian tidak dapat diproses. Periksa kembali data yang dikirim.',
                429 => 'Terlalu banyak permintaan. Coba kembali beberapa saat lagi.',
            ];
            if (! isset($labels[$status])) {
                return null;
            }

            $message = $labels[$status];
            $detail = $exception->getMessage();
            if (($status === 403 && preg_match('/^(Akses|Anda|Email|Program studi) /', $detail))
                || (in_array($status, [409, 422], true) && $detail !== '')) {
                $message = $detail;
            }
            $headers = $exception->getHeaders();

            return $request->expectsJson()
                ? response()->json(['message' => $message], $status, $headers)
                : response()->view('errors.academic-service', compact('status', 'message'), $status, $headers);
        });
    })->create();
