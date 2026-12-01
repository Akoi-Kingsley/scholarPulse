<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCourseRequest extends FormRequest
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
        $caWeight = (int) $this->input('ca_weight', 40);
        $examWeight = max(0, 100 - $caWeight);

        return [
            'code' => ['required', 'string', 'max:24'],
            'title' => ['required', 'string', 'max:255'],
            'credit_hours' => ['required', 'integer', 'min:1', 'max:12'],
            'ca_weight' => ['required', 'integer', Rule::in([30, 40])],
            'ca_score' => ['nullable', 'numeric', 'min:0', "max:{$caWeight}"],
            'exam_score' => ['nullable', 'numeric', 'min:0', "max:{$examWeight}"],
            'total_score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'grade' => ['nullable', 'string', Rule::in(['A', 'B+', 'B', 'C+', 'C', 'D+', 'D', 'E', 'F', 'IC', 'I'])],
            'is_simulated' => ['nullable', 'boolean'],
            'is_retake' => ['nullable', 'boolean'],
            'replaces_course_id' => ['nullable', 'integer', 'exists:courses,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $caWeight = (int) $this->input('ca_weight', 40);
        $examWeight = max(0, 100 - $caWeight);

        return [
            'ca_score.max' => "CA score cannot exceed the CA weight of {$caWeight}.",
            'exam_score.max' => "Exam score cannot exceed the Exam weight of {$examWeight}.",
        ];
    }
}
