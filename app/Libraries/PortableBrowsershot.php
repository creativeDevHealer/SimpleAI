<?php

namespace App\Libraries;

use Spatie\Browsershot\Browsershot;

/**
 * Browsershot that also renders on Windows.
 *
 * Browsershot hands Chrome its temporary HTML file as "file://" + path. On
 * Windows that becomes file://C:\...\index.html, which Chrome cannot open
 * (ERR_TOO_MANY_REDIRECTS), so there the URL is rebuilt as
 * file:///C:/.../index.html. On Linux the URL is left exactly as Browsershot
 * builds it.
 */
class PortableBrowsershot extends Browsershot
{
    protected function createTemporaryHtmlFile(): string
    {
        $url = parent::createTemporaryHtmlFile();
        if (DIRECTORY_SEPARATOR !== '\\') {
            return $url;
        }

        $path = substr($url, strlen('file://'));
        return 'file:///' . ltrim(str_replace('\\', '/', $path), '/');
    }
}
