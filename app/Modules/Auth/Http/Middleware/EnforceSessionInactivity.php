<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Middleware;

use App\Models\User;
use App\Modules\AuditLog\Enums\AuditEvent;
use App\Modules\AuditLog\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Oturum hareketsizlik zaman aşımı ara katmanı.
 *
 * Belirlenen süre boyunca işlem yapılmayan veya eski "beni hatırla" çereziyle
 * canlandırılan oturumları güvenlik nedeniyle sonlandırır.
 */
class EnforceSessionInactivity
{
    private const SESSION_KEY = 'auth.last_activity_at';

    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        $timeoutSeconds = max(60, (int) config('hotel.session_idle_timeout_minutes', 15) * 60);
        $lastActivity = $request->session()->get(self::SESSION_KEY);
        $now = now()->getTimestamp();

        $isIdleExpired = (is_int($lastActivity) || is_numeric($lastActivity))
            && ($now - (int) $lastActivity) >= $timeoutSeconds;

        if (Auth::viaRemember() || $isIdleExpired) {
            return $this->expireSession($request);
        }

        $request->session()->put(self::SESSION_KEY, $now);

        return $next($request);
    }

    private function expireSession(Request $request): Response
    {
        $user = Auth::user();

        if ($user instanceof User) {
            $rememberToken = $user->getRememberToken();

            if ($rememberToken !== null && $rememberToken !== '') {
                $user->forceFill(['remember_token' => null])->saveQuietly();
            }

            // Çıkıştan ÖNCE kaydedilir; sonrasında oturum kullanıcısı kalmaz.
            $this->auditLogger->log(
                AuditEvent::Logout,
                $user,
                newValues: ['reason' => 'session_timeout'],
                user: $user,
            );
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Cookie::queue(Cookie::forget(Auth::guard()->getRecallerName()));

        $message = __('auth.session_expired');

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 401);
        }

        return redirect()->route('login')->with('status', $message);
    }
}
