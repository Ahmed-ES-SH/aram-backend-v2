<?php

namespace App\Support\Helpers;

use Illuminate\Http\UploadedFile;

/**
 * The extension to save an upload under, read from the file's content and never from the name
 * the client sent. A client-chosen extension such as `.php` would let a public file run as code.
 */
class UploadExtension
{
    /**
     * Extensions a web server may run as code; such files are saved as `.bin` instead.
     */
    private const EXECUTABLE = ['php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8', 'pht', 'phps', 'cgi', 'pl', 'py', 'sh', 'asp', 'aspx', 'jsp', 'html', 'htm', 'shtml'];

    public static function for(UploadedFile $file): string
    {
        $extension = strtolower((string) $file->guessExtension());

        return $extension === '' || in_array($extension, self::EXECUTABLE, true) ? 'bin' : $extension;
    }
}
