<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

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

    /**
     * Remove the authenticated user's profile image.
     * Deletes the Cloudinary asset (if any) and clears both columns.
     */
    public function removeProfileImage(Request $request)
    {
        $user = $request->user();

        if ($user->profile_image_public_id) {
            cloudinary()->destroy($user->profile_image_public_id);
        }

        $user->update([
            'profile_image' => null,
            'profile_image_public_id' => null,
        ]);

        return response()->json([
            'profile_image' => null,
        ]);
    }

    /**
     * Update the authenticated user's name, email, and phone.
     */
    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,' . $user->id,
            'phone' => 'nullable|string|max:30',
        ]);

        $user->update($validated);

        return response()->json($user->fresh());
    }

    /**
     * Update the authenticated user's password.
     * Requires the current password to be re-entered.
     */
    public function updatePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user = $request->user();

        if (!Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        return response()->json(['message' => 'Password updated successfully']);
    }
}
