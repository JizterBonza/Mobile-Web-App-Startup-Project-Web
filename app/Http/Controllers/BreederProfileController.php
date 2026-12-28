<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;

class BreederProfileController extends Controller
{
    public function show(User $breeder): JsonResponse
    {
        abort_unless($breeder->isActiveBreeder(), 404, 'Breeder not found.');

        $breeder->load(['userDetail', 'gamefarm']);
        $gamefarm = $breeder->gamefarm;

        return response()->json([
            'id' => $breeder->id,
            'first_name' => $breeder->userDetail?->first_name,
            'last_name' => $breeder->userDetail?->last_name,
            'user_type' => $breeder->user_type,
            'gamefarm' => $gamefarm ? [
                'id' => $gamefarm->id,
                'name' => $gamefarm->name,
                'bloodlines' => $gamefarm->bloodlines,
                'logo_path' => $gamefarm->logo_path,
                'membership_certificate_path' => $gamefarm->membership_certificate_path,
                'facility_images' => $gamefarm->facility_images ?? [],
                'primary_facility_index' => $gamefarm->primary_facility_index,
                'street' => $gamefarm->street,
                'barangay' => $gamefarm->barangay,
                'city' => $gamefarm->city,
                'province' => $gamefarm->province,
                'postal_code' => $gamefarm->postal_code,
                'latitude' => $gamefarm->latitude,
                'longitude' => $gamefarm->longitude,
            ] : null,
        ]);
    }
}
