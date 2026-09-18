<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AssignMechanicRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->level === 3;
    }

    public function rules(): array
    {
        return ['id_mekanik' => ['required', 'integer', 'min:1']];
    }
}
