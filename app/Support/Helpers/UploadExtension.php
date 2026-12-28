<?php

namespace App\Support\Helpers;

use Illuminate\Http\UploadedFile;

/**
 * The extension to save an upload under, read from the file's content and never from the name
 * the client sent.
 *
 * Only extensions on the allow list are kept. Anything else is saved as `.bin`, which a web
 * server sends as a download, so a file that a browser would run (a script, an HTML page,
 * an SVG with a script in it) never runs from our domain even when a route forgot to
 * validate its type. Routes still refuse such files up front with the rules in UploadRules.
 */
class UploadExtension
{
    /**
     * Images, documents, audio and video that browsers only display or download.
     */
    private const SAFE = [
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp',
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv',
        'mp3', 'm4a', 'wav', 'ogg', 'oga', 'weba',
        'mp4', 'webm', 'mov', 'm4v',
    ];

    public static function for(UploadedFile $file): string
    {
        $extension = self::office($file) ?? strtolower((string) $file->guessExtension());

        return in_array($extension, self::SAFE, true) ? $extension : 'bin';
    }

    /**
     * The extension of a Word, Excel or PowerPoint file whose content shows only its container.
     * These files are zip archives, and one saved by LibreOffice reads as a plain zip. Then the
     * client's extension decides; the worst it can do is name a zip `.docx`, which browsers download.
     */
    public static function office(UploadedFile $file): ?string
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $isUnclear = in_array($file->getMimeType(), ['application/zip', 'application/octet-stream'], true);

        return $isUnclear && in_array($extension, ['docx', 'xlsx', 'pptx'], true) ? $extension : null;
    }

    /**
     * A client file name without its extension, reduced to letters, digits, `_` and `-`, so it is
     * safe in a path and a URL. Empty names become `file`.
     */
    public static function safeBaseName(UploadedFile $file): string
    {
        $name = preg_replace('/[^A-Za-z0-9_\-]/', '_', pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));

        return substr((string) $name, 0, 80) ?: 'file';
    }
}
