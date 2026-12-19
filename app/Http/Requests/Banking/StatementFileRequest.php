<?php

declare(strict_types=1);

namespace App\Http\Requests\Banking;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * A CSV statement upload (FR-6.1), for preview or import. Five megabytes at
 * most (about 10,000 rows from any bank seen); the extension must be .csv
 * or .txt and the content text, since browsers report CSV under several
 * MIME types. The mapping is required to import and optional to preview.
 */
final class StatementFileRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $importing = $this->routeIs('bank-statements.store');

        return [
            'file' => [
                'required', 'file', 'max:5120', 'extensions:csv,txt',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value instanceof UploadedFile && str_contains((string) file_get_contents($value->getRealPath(), length: 8192), "\0")) {
                        $fail('The file must be a CSV text file.');
                    }
                },
            ],
            'mapping' => [$importing ? 'required' : 'nullable', 'array'],
        ];
    }

    public function content(): string
    {
        /** @var UploadedFile $file */
        $file = $this->file('file');

        return (string) file_get_contents($file->getRealPath());
    }

    public function filename(): string
    {
        /** @var UploadedFile $file */
        $file = $this->file('file');

        return $file->getClientOriginalName();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function mapping(): ?array
    {
        $mapping = $this->input('mapping');

        return is_array($mapping) ? $mapping : null;
    }
}
