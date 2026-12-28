<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * Photos are left out because a photo sent as a file would keep the place it was taken.
 * ZIP files are left out because they could hold such photos.
 */
class StoreFileRequest extends FormRequest
{
    public const EXTENSIONS = ['pdf', 'docx', 'xlsx', 'csv', 'txt'];

    private const MAX_KILOBYTES = 20 * 1024;

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['file' => [
            'bail', 'required', 'file', 'max:'.self::MAX_KILOBYTES, 'extensions:'.implode(',', self::EXTENSIONS),
            // Word and Excel files are ZIP files inside, and are often detected as that.
            'mimetypes:application/pdf,application/zip,text/plain,text/csv,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $wrongType = 'Attachments can be PDF, Word, Excel, CSV or text files.';

        return [
            'file.uploaded' => 'That file is larger than the server accepts.',
            'file.max' => 'That file is over '.(self::MAX_KILOBYTES / 1024).' MB.',
            'file.extensions' => $wrongType,
            'file.mimetypes' => $wrongType,
        ];
    }

    /** The largest file in bytes that both this site and the server's PHP settings accept. */
    public static function maxBytes(): int
    {
        return (int) min(self::MAX_KILOBYTES * 1024, UploadedFile::getMaxFilesize());
    }
}
