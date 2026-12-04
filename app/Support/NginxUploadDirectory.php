<?php

namespace App\Support;

final class NginxUploadDirectory
{
    public const PATH = '/tmp/nginx-client-body';

    public static function ensure(string $path = self::PATH): bool
    {
        // Do not follow a link or replace an unexpected filesystem entry.
        clearstatcache(true, $path);
        if (is_link($path)) {
            return false;
        }

        if (is_dir($path)) {
            return is_writable($path);
        }

        if (file_exists($path)) {
            return false;
        }

        // A concurrent request may have created it after the existence check.
        @mkdir($path, 0700);
        clearstatcache(true, $path);

        return ! is_link($path) && is_dir($path) && is_writable($path);
    }
}
