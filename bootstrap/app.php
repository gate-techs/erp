<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
  ->withRouting(
    web: __DIR__.'/../routes/web.php',
    commands: __DIR__.'/../routes/console.php',
    health: '/up',
  )
  ->withMiddleware(function (Middleware $middleware) {
    $middleware->trustProxies(at: '*');
    $middleware->web(append: [
      \App\Http\Middleware\SetLocale::class,
    ]);
    $middleware->alias([
      'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
      'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
      'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
    ]);
  })
  ->withExceptions(function (Exceptions $exceptions) {
    $handleExpired = function (\Illuminate\Http\Request $request) {
      if ($request->expectsJson() || $request->ajax()) {
        return response()->json([
          'message' => app()->getLocale() === 'ar'
            ? 'انتهت صلاحية الجلسة، جاري تحديث الصفحة...'
            : 'Session expired. Refreshing...',
          'csrf_token' => csrf_token(),
          'expired' => true,
        ], 419);
      }

      if ($request->hasSession()) {
        $request->session()->regenerateToken();
      }

      $message = app()->getLocale() === 'ar'
        ? 'انتهت صلاحية الصفحة، يرجى المحاولة مرة أخرى.'
        : 'Your session expired. Please try again.';

      if (! auth()->check() || $request->is('login', 'logout')) {
        return redirect()->route('login')
          ->withInput($request->except('password', '_token'))
          ->with('status', $message);
      }

      return redirect()->back()
        ->withInput($request->except('password', '_token'))
        ->with('warning', $message);
    };

    $exceptions->render(function (\Illuminate\Session\TokenMismatchException $e, \Illuminate\Http\Request $request) use ($handleExpired) {
      return $handleExpired($request);
    });

    $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, \Illuminate\Http\Request $request) use ($handleExpired) {
      if ($e->getStatusCode() === 419) {
        return $handleExpired($request);
      }
    });
  })->create();