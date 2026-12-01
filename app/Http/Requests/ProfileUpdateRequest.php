<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Services\GradeCalculationService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $presetKey = (string) $this->input('university_preset', $this->user()?->university_preset ?? 'ucc');
        $preset = app(GradeCalculationService::class)->getPreset($presetKey, $this->input('grading_system', $this->user()?->grading_system));
        $maxTarget = (float) $preset['scale_max'];

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_avatar' => ['nullable', 'boolean'],
            'university_preset' => ['sometimes', 'required', 'string', Rule::in(array_keys(GradeCalculationService::presets()))],
            'institution' => ['nullable', 'string', 'max:255'],
            'program_of_study' => ['nullable', 'string', 'max:255'],
            'bio' => ['nullable', 'string', 'max:200'],
            'show_level_publicly' => ['nullable', 'boolean'],
            'share_progress_with_peers' => ['nullable', 'boolean'],
            'grading_system' => ['sometimes', 'required', 'string', Rule::in(['cgpa', 'cwa'])],
            'current_level' => ['sometimes', 'required', 'integer', 'min:100', 'max:900'],
            'target_score' => ['nullable', 'numeric', 'min:0', "max:{$maxTarget}"],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $presetKey = (string) $this->input('university_preset', $this->user()?->university_preset ?? 'ucc');
        $preset = app(GradeCalculationService::class)->getPreset($presetKey, $this->input('grading_system', $this->user()?->grading_system));
        $maxTarget = number_format((float) $preset['scale_max'], 2);

        return [
            'avatar.max' => 'Your profile picture must be smaller than 5MB.',
            'avatar.mimes' => 'Please upload a JPG, JPEG, PNG, or WEBP image.',
            'target_score.max' => "Target score cannot exceed {$maxTarget} for {$preset['short_name']}.",
        ];
    }
}
