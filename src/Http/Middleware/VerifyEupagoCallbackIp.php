<?php

declare(strict_types=1);

namespace DigitaldevLx\LaravelEupago\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts the EuPago callback to a configured allowlist of source IPs.
 *
 * Off by default: when `eupago.allowed_ips` is empty every IP is accepted, so
 * existing installations keep working. Populate EUPAGO_ALLOWED_IPS with the
 * EuPago callback source IPs to enable origin authentication.
 */
class VerifyEupagoCallbackIp
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var array<int, string> $allowed */
        $allowed = (array) config('eupago.allowed_ips', []);

        if ($allowed !== [] && ! in_array($request->ip(), $allowed, true)) {
            abort(403, 'Forbidden');
        }

        return $next($request);
    }
}
