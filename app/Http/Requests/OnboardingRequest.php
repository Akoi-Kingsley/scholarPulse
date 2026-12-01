<?php

namespace App\Http\Requests;

use App\Services\GradeCalculationService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OnboardingRequest extends FormRequest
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
        $presetKey = (string) $this->input('university_preset', 'ucc');
        $preset = app(GradeCalculationService::class)->getPreset($presetKey, $this->input('grading_system'));
        $maxTarget = (float) $preset['scale_max'];

        return [
            'avatar' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:3072'],
            'university_preset' => ['sometimes', 'required', 'string', Rule::in(array_keys(GradeCalculationService::presets()))],
            'institution' => ['required', 'string', 'max:255'],
            'program_of_study' => ['required', 'string', 'max:255'],
            'grading_system' => ['sometimes', 'required', 'string', Rule::in(['cgpa', 'cwa'])],
            'current_level' => ['required', 'integer', 'min:100', 'max:900'],
            'target_score' => ['nullable', 'numeric', 'min:0', "max:{$maxTarget}"],
            'prior_credits' => ['nullable', 'integer', 'min:0', 'max:400'],
            'prior_cumulative_score' => ['nullable', 'numeric', 'min:0', "max:{$maxTarget}"],
            'level_100_gpa' => ['nullable', 'numeric', 'min:0', "max:{$maxTarget}"],
            'level_100_credits' => ['nullable', 'integer', 'min:0', 'max:100'],
            'level_200_gpa' => ['nullable', 'numeric', 'min:0', "max:{$maxTarget}"],
            'level_200_credits' => ['nullable', 'integer', 'min:0', 'max:100'],
            'create_initial_term' => ['nullable', 'boolean'],
            'academic_year' => ['nullable', 'string', 'max:32'],
            'semester' => ['nullable', 'integer', Rule::in([1, 2, 3])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $presetKey = (string) $this->input('university_preset', 'ucc');
        $preset = app(GradeCalculationService::class)->getPreset($presetKey, $this->input('grading_system'));
        $maxTarget = number_format((float) $preset['scale_max'], 2);

        return [
            'avatar.max' => 'Your profile picture must be smaller than 2MB.',
            'avatar.mimes' => 'Please upload a JPG, JPEG, PNG, or WEBP image.',
            'target_score.max' => "Target score cannot exceed {$maxTarget} for {$preset['short_name']}.",
        ];
    }
}
