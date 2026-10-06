<?php

namespace App\Filters;

use CodeIgniter\HTTP\RequestInterface;

/**
 * Files the browser itself fetches.
 *
 * A new tab, an in-app browser on a device or an `<img>` tag cannot carry the
 * Authorization header, so these few read-only endpoints accept the token in the
 * query string instead. Every other API route keeps requiring the header.
 */
trait BrowserViewToken
{
    /** Paths that may authenticate with `?token=`, without the leading slash. */
    private array $browserViewPaths = [
        // A PDF stored in an organization folder.
        '#(?:^|/)api/folder-files/[0-9a-f-]{36}$#i',
        // The stored PDF of a price quote.
        '#(?:^|/)api/quotes/[0-9a-f-]{36}/pdf$#i',
        // A photo, video frame or plan page collected for a price quote.
        '#(?:^|/)api/quotes/[0-9a-f-]{36}/attachments/[0-9a-f-]{36}$#i',
    ];

    private function browserViewToken(RequestInterface $request, string $path): ?string
    {
        if (strtoupper($request->getMethod()) !== 'GET' || !method_exists($request, 'getGet')) {
            return null;
        }

        $normalizedPath = trim($path, '/');
        foreach ($this->browserViewPaths as $pattern) {
            if (preg_match($pattern, $normalizedPath) !== 1) {
                continue;
            }

            $token = trim((string) $request->getGet('token'));
            return $token !== '' ? $token : null;
        }

        return null;
    }
}
