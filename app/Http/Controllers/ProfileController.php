<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AvatarService;
use App\Services\GradeCalculationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
            'universityPresets' => GradeCalculationService::presets(),
        ]);
    }

    public function update(
        Request $request,
        AvatarService $avatarService,
        GradeCalculationService $gradeService
    ): RedirectResponse {
        $user = $request->user();

        // Check raw uploaded file BEFORE validation so PHP upload errors (e.g. UPLOAD_ERR_INI_SIZE)
        // surface their exact human-readable diagnostic message instead of generic "failed to upload".
        $rawAvatar = $request->files->get('avatar');
        if ($rawAvatar instanceof UploadedFile && ! $rawAvatar->isValid()) {
            return Redirect::back()
                ->withErrors(['avatar' => $rawAvatar->getErrorMessage()])
                ->withInput();
        }

        if ($request->hasFile('avatar') && ! $request->file('avatar')->isValid()) {
            return Redirect::back()
                ->withErrors(['avatar' => $request->file('avatar')->getErrorMessage()])
                ->withInput();
        }

        $presetKey = (string) $request->input('university_preset', $user->university_preset ?? 'ucc');
        $preset = $gradeService->getPreset($presetKey, $request->input('grading_system', $user->grading_system));
        $maxTarget = (float) $preset['scale_max'];
        $maxTargetFormatted = number_format($maxTarget, 2);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($user->id),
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
        ], [
            'avatar.max' => 'Your profile picture must be smaller than 5MB.',
            'avatar.mimes' => 'Please upload a JPG, JPEG, PNG, or WEBP image.',
            'target_score.max' => "Target score cannot exceed {$maxTargetFormatted} for {$preset['short_name']}.",
        ]);

        $user->fill(collect($validated)->except(['avatar', 'remove_avatar', 'show_level_publicly', 'share_progress_with_peers'])->toArray());

        if ($request->has('privacy_settings_submitted') || $request->has('show_level_publicly') || $request->has('share_progress_with_peers')) {
            $user->show_level_publicly = $request->boolean('show_level_publicly');
            $user->share_progress_with_peers = $request->boolean('share_progress_with_peers');
        }

        // Automatically sync grading_system when a non-custom university preset is chosen
        if (isset($validated['university_preset']) && $validated['university_preset'] !== 'custom') {
            $selectedPreset = $gradeService->getPreset($validated['university_preset']);
            $user->grading_system = $selectedPreset['grading_system'];
        }

        if ($request->boolean('remove_avatar')) {
            $avatarService->remove($user);
            $user->google_avatar_url = null;
        }

        if ($request->hasFile('avatar')) {
            $file = $request->file('avatar');
            $realPath = $file->getRealPath();

            if ($realPath === false || ! is_readable($realPath)) {
                return Redirect::back()
                    ->withErrors(['avatar' => 'Unable to read the uploaded temporary image file. Please try again.'])
                    ->withInput();
            }

            $contents = file_get_contents($realPath);
            if ($contents === false) {
                return Redirect::back()
                    ->withErrors(['avatar' => 'Unable to read the uploaded image stream. Please try again.'])
                    ->withInput();
            }

            $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'png');
            if ($extension === 'jpeg') {
                $extension = 'jpg';
            }
            $filename = Str::uuid()->toString().'.'.$extension;
            $relativePath = 'avatars/'.$filename;

            // Stream-based save bypasses Windows/OneDrive file-move locks cleanly
            Storage::disk('public')->put($relativePath, $contents);

            if ($user->avatar_path && ! filter_var($user->avatar_path, FILTER_VALIDATE_URL)) {
                Storage::disk('public')->delete($user->avatar_path);
            }

            $user->avatar_path = $relativePath;
        }

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    public function destroyAvatar(Request $request, AvatarService $avatarService): RedirectResponse
    {
        $user = $request->user();
        $avatarService->remove($user);
        $user->google_avatar_url = null;
        $user->save();

        return Redirect::route('profile.edit')->with('status', 'avatar-removed');
    }

    public function destroy(Request $request, AvatarService $avatarService): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        $avatarService->remove($user);

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
