<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStudyPlanRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:255'],
            'target_weekly_hours' => ['nullable', 'numeric', 'min:0.5', 'max:60'],
            'syllabus_file' => ['nullable', 'file', 'mimes:pdf,doc,docx,txt,jpg,jpeg,png', 'max:20480'],
            'raw_text' => ['nullable', 'string', 'max:50000'],
            'template_weeks' => ['nullable', 'integer', Rule::in([12, 14])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'syllabus_file.max' => 'The uploaded file is too large. Please upload a syllabus file under 20MB (or compress large PDFs first).',
            'syllabus_file.mimes' => 'Accepted file types: PDF, DOC, DOCX, TXT, JPG, JPEG, or PNG.',
        ];
    }
}
