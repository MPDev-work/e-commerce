<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function uploadProfileImage(Request $request)
    {
        $request->validate([
            'profile_image' => 'required|image|max:2048', 
        ]);

        $user = $request->user();

        // Delete old Cloudinary image if one exists
        if ($user->profile_image_public_id) {
            cloudinary()->destroy($user->profile_image_public_id);
        }

        $result = cloudinary()->upload($request->file('profile_image')->getRealPath(), [
            'folder' => 'profile-images',
        ]);

        $user->update([
            'profile_image' => $result->getSecurePath(),
            'profile_image_public_id' => $result->getPublicId(),
        ]);

        return response()->json([
            'profile_image' => $user->profile_image,
        ]);
    }
}
