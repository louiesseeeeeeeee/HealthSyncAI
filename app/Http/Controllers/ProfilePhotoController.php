<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfilePhotoController extends Controller
{
    public function __invoke(Request $request, User $user): StreamedResponse
    {
        $viewer = $request->user();
        abort_unless(
            $viewer !== null
                && ($viewer->is($user)
                    || ($viewer->hasWorkspaceAccess() && ($viewer->isClinicStaff() || $viewer->isAdmin()))),
            403,
        );
        abort_if(blank($user->profile_photo_path), 404);

        $disk = Storage::disk(config('jetstream.profile_photo_disk'));
        abort_unless($disk->exists($user->profile_photo_path), 404);

        return $disk->response($user->profile_photo_path, headers: [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
