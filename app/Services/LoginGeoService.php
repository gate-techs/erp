<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserLoginLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class LoginGeoService
{
    /**
     * Record the user's IP address and country code on login,
     * keeping a capped history (latest 20 logins per user) to prevent DB bloat.
     */
    public function record(User $user, ?Request $request = null, string $source = 'dashboard'): void
    {
        $request = $request ?? request();
        $ip = $request?->ip();

        if (! $ip) {
            return;
        }

        $countryCode = $this->resolveCountryCode($ip, $request);
        $now = now();

        $user->forceFill([
            'last_login_ip'      => $ip,
            'last_login_country' => $countryCode,
            'last_login_at'      => $now,
        ])->saveQuietly();

        UserLoginLog::create([
            'user_id'      => $user->id,
            'ip_address'   => $ip,
            'country_code' => $countryCode,
            'source'       => $source,
            'user_agent'   => substr((string) ($request?->userAgent() ?? ''), 0, 255),
            'logged_in_at' => $now,
        ]);

        // Keep only the latest 20 login records per user
        $keepIds = UserLoginLog::where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(20)
            ->pluck('id');

        if ($keepIds->count() === 20) {
            UserLoginLog::where('user_id', $user->id)
                ->whereNotIn('id', $keepIds)
                ->delete();
        }
    }

    protected function resolveCountryCode(string $ip, ?Request $request): ?string
    {
        // 1. Instant header check (Cloudflare / Proxy)
        $headerCountry = $request?->header('CF-IPCountry') ?? $request?->header('X-Country-Code');
        if ($headerCountry && strlen($headerCountry) <= 10 && strtoupper($headerCountry) !== 'XX') {
            return strtoupper($headerCountry);
        }

        // 2. Local / Private IP check
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return 'LOCAL';
        }

        // 3. Cached lookup (7 days) with short timeout so login never stalls
        return Cache::remember("ip_country_{$ip}", now()->addDays(7), function () use ($ip) {
            try {
                $response = Http::timeout(1.5)->get("http://ip-api.com/json/{$ip}?fields=countryCode");
                if ($response->successful()) {
                    $code = $response->json('countryCode');
                    return $code ? strtoupper((string) $code) : null;
                }
            } catch (\Throwable) {
                // Fail silently so login is never blocked
            }

            return null;
        });
    }
}
