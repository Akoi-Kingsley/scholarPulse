<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class AvatarService
{
    /**
     * Store a new profile picture on the public disk and delete any previous avatar.
     */
    public function upload(User $user, UploadedFile $file): string
    {
        $this->deleteFile($user->avatar_path);

        return $file->store('avatars', 'public');
    }

    /**
     * Remove the user's current profile picture from storage and clear avatar_path.
     */
    public function remove(User $user): void
    {
        $this->deleteFile($user->avatar_path);

        $user->avatar_path = null;
    }

    /**
     * Delete a relative path from the public disk if present.
     */
    protected function deleteFile(?string $path): void
    {
        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }
}
