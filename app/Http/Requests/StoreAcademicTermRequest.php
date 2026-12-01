<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAcademicTermRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'level' => ['required', 'integer', 'min:100', 'max:900'],
            'semester' => ['required', 'integer', Rule::in([1, 2, 3])],
            'academic_year' => ['required', 'string', 'max:32'],
            'is_current' => ['nullable', 'boolean'],
        ];
    }
}
