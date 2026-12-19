<?php

declare(strict_types=1);

namespace App\Http\Requests\Attachments;

use Illuminate\Foundation\Http\FormRequest;

/**
 * FR-4.3: receipts as images or PDFs, up to 10 MB. The type is checked from
 * the file's content, not its name.
 */
final class AttachmentRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:10240', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf'],
        ];
    }
}
