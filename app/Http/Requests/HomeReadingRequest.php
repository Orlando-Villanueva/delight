<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HomeReadingRequest extends FormRequest
{
    public function rules(): array
    {
        $chapter = ['required_unless:action,apply', 'prohibited_if:action,apply', 'integer', 'min:1'];

        return [
            'revision' => ['required', 'string', 'size:64'],
            'action' => ['required', Rule::in(['plan', 'apply', 'independent'])],
            'book_id' => $chapter,
            'chapter' => $chapter,
        ];
    }
}
