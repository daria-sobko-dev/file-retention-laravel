<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the task has no users or auth
    }

    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'max:'.config('filestore.max_kb'),
                // Both rules look at the real content (finfo), so "virus.exe" renamed to "virus.pdf" fails.
                'mimes:'.implode(',', config('filestore.allowed_extensions')),
                'mimetypes:'.implode(',', config('filestore.allowed_mimes')),
            ],
        ];
    }

    /** The name's extension must match the real content: a PDF renamed to ".docx" is rejected too. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $file = $this->file('file');
                if ($validator->errors()->has('file') || ! $file) {
                    return;
                }
                if (strtolower($file->getClientOriginalExtension()) !== $file->guessExtension()) {
                    $validator->errors()->add('file', 'The file extension does not match its content.');
                }
            },
        ];
    }

    public function messages(): array
    {
        $mb = round(config('filestore.max_kb') / 1024);

        return [
            'file.required' => 'Choose a file to upload.',
            'file.uploaded' => "The file is larger than {$mb} MB.",
            'file.max' => "The file is larger than {$mb} MB.",
            'file.mimes' => 'Only PDF and DOCX files are allowed.',
            'file.mimetypes' => 'Only PDF and DOCX files are allowed.',
        ];
    }
}
