<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RejectServisRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->level === 3;
    }

    public function rules(): array
    {
        return ['alasan' => ['required', 'string', 'max:1000']];
    }
}
