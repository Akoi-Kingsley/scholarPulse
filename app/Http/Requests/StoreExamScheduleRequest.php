<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExamScheduleRequest extends FormRequest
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
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'exam_type' => ['required', 'string', Rule::in(['quiz', 'midsem', 'practical', 'final'])],
            'exam_date' => ['required', 'date'],
            'start_time' => ['nullable', 'string', 'max:16'],
            'venue' => ['nullable', 'string', 'max:255'],
        ];
    }
}
