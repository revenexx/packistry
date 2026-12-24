<?php

declare(strict_types=1);

namespace App\Http;

use Illuminate\Http\Request;

/**
 * Finds the access token of a request: the Bearer token, or the password of
 * Basic auth for clients that cannot send Bearer tokens to a Composer
 * repository (Dependabot). The username is ignored.
 */
final class RequestToken
{
    public static function from(Request $request): ?string
    {
        $bearer = $request->bearerToken();

        if ($bearer !== null && $bearer !== '') {
            return $bearer;
        }

        // Read from the header: PHP_AUTH_PW is not set by every server.
        $header = (string) $request->header('Authorization');

        if (preg_match('/^Basic +(\S+)$/i', $header, $matches) !== 1) {
            return null;
        }

        $credentials = base64_decode($matches[1], true);

        if ($credentials === false || ! str_contains($credentials, ':')) {
            return null;
        }

        return explode(':', $credentials, 2)[1];
    }
}
