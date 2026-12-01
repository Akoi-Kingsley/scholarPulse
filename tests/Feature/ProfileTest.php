<?php

namespace Tests\Feature;

use App\Models\Discussion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }

    public function test_user_can_upload_replace_and_render_avatar_across_header_sidebar_profile_and_hub(): void
    {
        Storage::fake('public');

        $user = User::factory()->create([
            'onboarding_completed' => true,
        ]);

        // 1. Upload PNG avatar (2.5MB - valid under 3072KB limit)
        $firstPhoto = UploadedFile::fake()->image('profile.png', 200, 200)->size(2500);

        $this->actingAs($user)
            ->patch('/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => $firstPhoto,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();
        $firstPath = $user->avatar_path;
        $this->assertNotNull($firstPath);
        $this->assertStringStartsWith('avatars/', $firstPath);
        Storage::disk('public')->assertExists($firstPath);
        $this->assertSame(asset('storage/'.$firstPath), $user->avatar_url);

        // 2. Renders immediately in Profile, Header & Sidebar (Dashboard), and Hub
        $expectedUrl = $user->avatar_url;

        $this->actingAs($user)
            ->get('/profile')
            ->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee($expectedUrl, false);

        // Header + Sidebar both render <x-user-avatar> on /dashboard
        $dashboardHtml = $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->getContent();
        $this->assertGreaterThanOrEqual(2, substr_count($dashboardHtml, $expectedUrl));

        // Hub renders user avatar on their discussion
        Discussion::create([
            'user_id' => $user->id,
            'normalized_course_code' => 'CSC 319',
            'tag' => 'question',
            'title' => 'Avatar check post',
            'body' => 'Testing Hub avatar rendering.',
        ]);

        $this->actingAs($user)
            ->get('/hub')
            ->assertOk()
            ->assertSee($expectedUrl, false);

        // 3. Uploading a replacement WEBP/JPG deletes the previous file from public storage
        $secondPhoto = UploadedFile::fake()->image('updated.jpg', 200, 200)->size(800);
        $this->actingAs($user)
            ->patch('/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => $secondPhoto,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($user->avatar_path);

        // 4. Rejects files over 5MB or non-images
        $tooBig = UploadedFile::fake()->image('huge.png')->size(6144);
        $this->actingAs($user)
            ->from('/profile')
            ->patch('/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => $tooBig,
            ])
            ->assertSessionHasErrors('avatar');

        // 5. Surfaces exact PHP upload error message instead of generic "failed to upload"
        $invalidUpload = new UploadedFile(
            path: tempnam(sys_get_temp_dir(), 'bad_avatar_'),
            originalName: 'too_big.jpg',
            mimeType: 'image/jpeg',
            error: UPLOAD_ERR_INI_SIZE,
            test: false
        );

        $this->actingAs($user)
            ->from('/profile')
            ->patch('/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => $invalidUpload,
            ])
            ->assertSessionHasErrors('avatar');

        $avatarErrors = session('errors')->get('avatar');
        $this->assertNotEmpty($avatarErrors);
        $this->assertStringNotContainsString('failed to upload', strtolower($avatarErrors[0]));

        // 6. Direct OAuth / external URL in avatar_path resolves cleanly without double-prefixing
        $externalUser = User::factory()->make([
            'avatar_path' => 'https://cdn.example.com/photos/student.webp',
        ]);
        $this->assertSame('https://cdn.example.com/photos/student.webp', $externalUser->avatar_url);
    }
}
