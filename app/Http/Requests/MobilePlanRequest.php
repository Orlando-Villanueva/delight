<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MobilePlanRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'revision' => ['required', 'string', 'size:64'],
            'action' => ['required', Rule::in(['start', 'resume', 'leave', 'log', 'apply'])],
            'start_day' => ['required_if:action,start', 'prohibited_unless:action,start', 'integer', Rule::in($this->route('plan')->getOrderedDayNumbers())],
            'day' => ['required_if:action,log,apply', 'prohibited_unless:action,log,apply', 'integer'],
            'chapter_key' => ['prohibited_unless:action,log', 'sometimes', 'required', 'string'],
        ];
    }
}
