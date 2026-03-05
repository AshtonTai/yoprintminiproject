<?php
namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UploadFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => 'required|file|mimes:csv,txt|max:51200',
        ];
    }

    public function messages(): array
    {
        return [
            'file.mimes' => 'Please upload a CSV file only',
            'file.max' => 'File size must not exceed 50MB',
        ];
    }
}
