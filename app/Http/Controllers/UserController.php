<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Agrivet;
use App\Models\ShippingPartner;
use App\Models\User;
use App\Models\UserDetail;
use App\Models\UserCredential;
use App\Models\Zone;
use App\Services\UserWelcomeEmailService;
use App\Support\PublicStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class UserController extends Controller
{
    /**
     * Display a listing of users.
     */
    public function index()
    {
        $currentUser = auth()->user();
        $query = User::with(['userDetail', 'userCredential', 'managedShippingPartner', 'managedAgrivet', 'agrivets', 'riderZones:id,name']);

        // If current user is Admin, filter to show only operational roles they manage
        if ($currentUser->user_type === 'admin') {
            $query->whereIn('user_type', ['vendor', 'veterinarian', 'breeder', 'rider', 'owner_manager', 'shipping_partner']);
        }

        $users = $query->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($user) {
                return [
                    'id' => $user->id,
                    'first_name' => $user->userDetail->first_name ?? '',
                    'middle_name' => $user->userDetail->middle_name ?? '',
                    'last_name' => $user->userDetail->last_name ?? '',
                    'email' => $user->userDetail->email ?? '',
                    'mobile_number' => $user->userDetail->mobile_number ?? '',
                    'zone_ids' => $user->riderZones->modelKeys(),
                    'zone_names' => $user->riderZones->pluck('name')->sort()->values(),
                    'company_name' => $user->managedShippingPartner->name ?? '',
                    'user_type' => $user->user_type,
                    'owner_manager_business_type' => $user->user_type === User::TYPE_OWNER_MANAGER
                        ? match (true) {
                            (bool) $user->farm_id && (bool) $user->agrivet_id => 'Farm and Agrivet',
                            (bool) $user->farm_id => 'Farm',
                            (bool) $user->agrivet_id => 'Agrivet',
                            default => 'Unassigned',
                        }
                        : null,
                    'status' => $user->effectiveStatus(),
                    'status_locked' => $user->accessLockedByOrganization(),
                    'username' => $user->userCredential->username ?? '',
                    'created_at' => $user->created_at->format('Y-m-d H:i:s'),
                    'updated_at' => $user->updated_at->format('Y-m-d H:i:s'),
                ];
            });

        return Inertia::render('Dashboard/Accounts', [
            'users' => $users,
            'zones' => Zone::orderBy('name')->get(['id', 'name', 'status']),
        ]);
    }

    public function checkEmail(Request $request)
    {
        $data = $request->validate(['email' => 'required|string|max:255']);

        return response()->json([
            'exists' => DB::table('user_details')->where('email', trim($data['email']))->exists(),
        ]);
    }

    /**
     * Show the dedicated add-admin wizard (super admin only).
     */
    public function createAdmin()
    {
        return Inertia::render('Dashboard/AddAdmin');
    }

    /**
     * Show the dedicated add-super-admin wizard (super admin only).
     */
    public function createSuperAdmin()
    {
        return Inertia::render('Dashboard/AddSuperAdmin');
    }

    /**
     * Multi-step vendor registration (Klasmeyt template parity): assign agrivet + shop, then create vendor via shop endpoint.
     */
    public function vendorRegistration()
    {
        $currentUser = auth()->user();

        $agrivetsQuery = Agrivet::with(['shops' => function ($query) {
            $query->orderBy('shop_name');
        }]);

        if ($currentUser->user_type === 'owner_manager') {
            $managedAgrivet = $currentUser->managedAgrivet;
            if (! $managedAgrivet) {
                return Inertia::render('Dashboard/VendorRegistration', [
                    'agrivets' => [],
                ]);
            }
            $agrivetsQuery->where('id', $managedAgrivet->id);
        }

        $agrivets = $agrivetsQuery
            ->orderBy('name')
            ->get()
            ->map(function ($agrivet) {
                return [
                    'id' => $agrivet->id,
                    'name' => $agrivet->name,
                    'shops' => $agrivet->shops->map(function ($shop) {
                        return [
                            'id' => $shop->id,
                            'shop_name' => $shop->shop_name,
                            'shop_city' => $shop->shop_city,
                        ];
                    }),
                ];
            });

        return Inertia::render('Dashboard/VendorRegistration', [
            'agrivets' => $agrivets,
        ]);
    }

    /**
     * Multi-step veterinarian registration (Klasmeyt template parity).
     */
    public function veterinarianRegistration()
    {
        return Inertia::render('Dashboard/VeterinarianRegistration');
    }

    /**
     * Multi-step rider registration (Klasmeyt template parity).
     */
    public function riderRegistration()
    {
        return Inertia::render('Dashboard/RiderRegistration', [
            'zones' => Zone::orderBy('name')->get(['id', 'name', 'status']),
        ]);
    }

    /**
     * Multi-step shipping partner registration, matching the other account wizards.
     */
    public function shippingPartnerRegistration()
    {
        return Inertia::render('Dashboard/ShippingPartnerRegistration');
    }

    /**
     * Placeholder for the template "Clear All Data" action (demo localStorage wipe).
     * A full platform reset is environment-specific and is not executed here.
     */
    public function clearAllPlatformData()
    {
        return redirect()->back()->with(
            'error',
            'Bulk platform data reset is not enabled for this installation. Use database maintenance tools if you need a full reset.',
        );
    }

    /**
     * Store a newly created user.
     */
    public function store(Request $request)
    {
        $currentUser = auth()->user();
        
        // Determine allowed user types based on current user's role
        $allowedUserTypes = ['super_admin', 'admin', 'vendor', 'veterinarian', 'customer', 'rider', 'owner_manager', 'shipping_partner'];
        if ($currentUser->user_type === 'admin') {
            // Admin can only create Vendors, Veterinarians, Riders, and Owner/Managers.
            // Breeders are created through the breeder registration wizard.
            $allowedUserTypes = ['vendor', 'veterinarian', 'rider', 'owner_manager', 'shipping_partner'];
        }

        $rules = [
            'first_name' => 'required|string|max:100',
            'middle_name' => 'nullable|string|max:100',
            'last_name' => 'required|string|max:100',
            'email' => 'required|string|email|max:255|unique:user_details,email',
            'mobile_number' => 'nullable|string|digits:11',
            'password' => 'required|string|min:6|confirmed',
            'username' => 'nullable|string|max:100|unique:user_credentials,username',
            'user_type' => ['required', 'string', 'in:' . implode(',', $allowedUserTypes)],
            'status' => 'nullable|string|in:active,inactive',
        ];

        if ($request->user_type === 'veterinarian') {
            $rules = array_merge($rules, [
                'vet_license_number' => 'required|string|max:100',
                'vet_license_expiration' => 'required|date',
                'vet_issuing_authority' => 'required|string|max:100',
                'vet_service_area' => 'required|string|max:255',
                'vet_specialization' => 'required|string|max:255',
                'vet_clinic_name' => 'nullable|string|max:255',
                'vet_clinic_address' => 'nullable|string',
                'license_front' => 'required|file|image|max:5120',
                'license_back' => 'required|file|image|max:5120',
            ]);
        }

        if ($request->user_type === 'rider') {
            $rules['mobile_number'] = 'required|string|digits:11';
            $rules = array_merge($rules, [
                'zone_ids' => 'sometimes|array',
                'zone_ids.*' => 'integer|distinct|exists:zones,id',
                'rider_license_number' => 'required|string|max:100',
                'rider_vehicle_type' => 'required|string|max:50',
                'rider_vehicle_brand' => 'required|string|max:100',
                'rider_vehicle_model' => 'required|string|max:100',
                'driving_license_front' => 'required|file|image|max:5120',
                'driving_license_back' => 'required|file|image|max:5120',
                'vehicle_registration' => 'required|file|image|max:5120',
            ]);
        }

        if ($request->user_type === 'shipping_partner') {
            $rules['mobile_number'] = 'required|string|digits:11';
            $rules = array_merge($rules, [
                'company_name' => 'required|string|max:255',
                'company_registered_name' => 'nullable|string|max:255',
                'company_address' => 'required|string|max:500',
                'company_city' => 'required|string|max:100',
                'company_province' => 'required|string|max:100',
                'company_contact_number' => 'required|string|digits:11',
                'company_service_area' => 'required|string|max:255',
                'company_permits' => 'nullable|string|max:1000',
            ]);
        }

        $request->validate($rules);

        try {
            DB::beginTransaction();

            // Generate username from email if not provided
            $username = $request->username ?? explode('@', $request->email)[0] . '_' . time();

            $vetDetail = [];
            if ($request->user_type === 'veterinarian') {
                $vetDetail = [
                    'vet_license_number' => $request->vet_license_number,
                    'vet_license_expiration' => $request->vet_license_expiration,
                    'vet_issuing_authority' => $request->vet_issuing_authority,
                    'vet_service_area' => $request->vet_service_area,
                    'vet_specialization' => $request->vet_specialization,
                    'vet_clinic_name' => $request->vet_clinic_name,
                    'vet_clinic_address' => $request->vet_clinic_address,
                ];
            }

            $riderDetail = [];
            if ($request->user_type === 'rider') {
                $riderDetail = [
                    'rider_license_number' => $request->rider_license_number,
                    'rider_vehicle_type' => $request->rider_vehicle_type,
                    'rider_vehicle_brand' => $request->rider_vehicle_brand,
                    'rider_vehicle_model' => $request->rider_vehicle_model,
                ];
            }

            $shippingPartner = null;
            if ($request->user_type === 'shipping_partner') {
                $ownerName = trim(implode(' ', array_filter([
                    $request->first_name,
                    $request->middle_name,
                    $request->last_name,
                ])));

                $shippingPartner = ShippingPartner::create([
                    'name' => $request->company_name,
                    'registered_business_name' => $request->company_registered_name,
                    'owner_name' => $ownerName !== '' ? $ownerName : null,
                    'address' => $request->company_address,
                    'city' => $request->company_city,
                    'province' => $request->company_province,
                    'contact_number' => $request->company_contact_number,
                    'email' => $request->email,
                    'service_area' => $request->company_service_area,
                    'permits' => $request->company_permits,
                    'status' => $request->status ?? 'active',
                ]);
            }

            // Create UserDetail
            $userDetail = UserDetail::create(array_merge([
                'first_name' => $request->first_name,
                'middle_name' => $request->middle_name ?? null,
                'last_name' => $request->last_name,
                'email' => $request->email,
                'mobile_number' => $request->mobile_number ?? null,
            ], $vetDetail, $riderDetail));

            // Create UserCredential
            $userCredential = UserCredential::create([
                'username' => $username,
                'password_hash' => Hash::make($request->password),
            ]);

            // Create User
            $userAttributes = [
                'user_detail_id' => $userDetail->id,
                'user_credential_id' => $userCredential->id,
                'status' => $request->status ?? 'active',
                'user_type' => $request->user_type,
            ];
            if ($shippingPartner) {
                $userAttributes['shipping_partner_id'] = $shippingPartner->id;
            }

            $user = User::create($userAttributes);
            if ($user->user_type === User::TYPE_RIDER && $request->has('zone_ids')) {
                $user->riderZones()->sync($request->input('zone_ids'));
            }

            if ($request->user_type === 'veterinarian' && $request->hasFile('license_front') && $request->hasFile('license_back')) {
                $frontPath = $request->file('license_front')->store("veterinarian-licenses/{$user->id}", 'public');
                $backPath = $request->file('license_back')->store("veterinarian-licenses/{$user->id}", 'public');
                $userDetail->update([
                    'vet_license_front_path' => $frontPath,
                    'vet_license_back_path' => $backPath,
                ]);
            }

            if (
                $request->user_type === 'rider'
                && $request->hasFile('driving_license_front')
                && $request->hasFile('driving_license_back')
                && $request->hasFile('vehicle_registration')
            ) {
                $dlFront = $request->file('driving_license_front')->store("rider-documents/{$user->id}", 'public');
                $dlBack = $request->file('driving_license_back')->store("rider-documents/{$user->id}", 'public');
                $reg = $request->file('vehicle_registration')->store("rider-documents/{$user->id}", 'public');
                $userDetail->update([
                    'rider_license_front_path' => $dlFront,
                    'rider_license_back_path' => $dlBack,
                    'rider_vehicle_registration_path' => $reg,
                ]);
            }

            DB::commit();

            if ($shippingPartner) {
                ActivityLog::log(
                    'created',
                    "Shipping partner created: {$shippingPartner->name}",
                    $shippingPartner,
                    null,
                    $shippingPartner->toArray()
                );
            }

            ActivityLog::log(
                'created',
                "User created: {$user->userDetail->email} (type: {$user->user_type})",
                $user,
                null,
                $user->toArray()
            );

            $emailSent = app(UserWelcomeEmailService::class)->send($user, $username, $request->password);

            // Redirect based on current user's role
            $redirectRoute = $currentUser->user_type === 'admin' 
                ? 'dashboard.admin.users.index' 
                : 'dashboard.super-admin.users.index';

            $successMessage = UserWelcomeEmailService::successMessage(
                $emailSent,
                $shippingPartner
                    ? 'Shipping partner and login created successfully.'
                    : 'User created successfully.'
            );

            return redirect()->route($redirectRoute)
                ->with('success', $successMessage);
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()
                ->withErrors(['error' => 'Failed to create user. Please try again.'])
                ->withInput();
        }
    }

    /**
     * Update the specified user.
     */
    public function update(Request $request, $id)
    {
        $currentUser = auth()->user();
        $user = User::with(['userDetail', 'userCredential'])->findOrFail($id);

        // If current user is Admin, ensure they can't edit Admin or Super Admin users
        if ($currentUser->user_type === 'admin') {
            if (in_array($user->user_type, ['admin', 'super_admin'])) {
                return redirect()->back()
                    ->withErrors(['error' => 'You do not have permission to edit this user.']);
            }
        }

        // Determine allowed user types based on current user's role
        $allowedUserTypes = ['super_admin', 'admin', 'vendor', 'veterinarian', 'breeder', 'customer', 'rider', 'owner_manager', 'shipping_partner'];
        if ($currentUser->user_type === 'admin') {
            // Admin can only update to Vendors, Veterinarians, Breeders, Riders, and Owner/Managers
            $allowedUserTypes = ['vendor', 'veterinarian', 'breeder', 'rider', 'owner_manager', 'shipping_partner'];
        }

        if (
            strtolower((string) ($request->input('status') ?? $user->status)) === User::STATUS_ACTIVE
            && ! $user->organizationAllowsAccess()
        ) {
            return redirect()->back()
                ->withErrors(['status' => 'This account stays inactive while its business is inactive.']);
        }

        $request->validate([
            'first_name' => 'required|string|max:100',
            'middle_name' => 'nullable|string|max:100',
            'last_name' => 'required|string|max:100',
            'email' => 'required|string|email|max:255|unique:user_details,email,' . $user->user_detail_id,
            'mobile_number' => 'nullable|string|digits:11',
            'password' => 'nullable|string|min:6|confirmed',
            'username' => 'nullable|string|max:100|unique:user_credentials,username,' . $user->user_credential_id,
            'user_type' => ['required', 'string', 'in:' . implode(',', $allowedUserTypes)],
            'status' => 'nullable|string|in:active,inactive',
            'zone_ids' => 'sometimes|array',
            'zone_ids.*' => 'integer|distinct|exists:zones,id',
        ]);

        try {
            DB::beginTransaction();

            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $user->load(['userDetail', 'userCredential', 'riderZones:id,name']);
            $oldValues = $user->toArray();
            if (isset($oldValues['user_credential'])) {
                $oldValues['user_credential'] = array_diff_key($oldValues['user_credential'], ['password_hash' => 1]);
            }

            // Update UserDetail
            $user->userDetail->update([
                'first_name' => $request->first_name,
                'middle_name' => $request->middle_name ?? null,
                'last_name' => $request->last_name,
                'email' => $request->email,
                'mobile_number' => $request->mobile_number ?? null,
            ]);

            // Update UserCredential
            $updateData = [];
            if ($request->filled('username')) {
                $updateData['username'] = $request->username;
            }
            if ($request->filled('password')) {
                $updateData['password_hash'] = Hash::make($request->password);
            }
            if (!empty($updateData)) {
                $user->userCredential->update($updateData);
            }

            // Update User
            $user->update([
                'status' => $request->status ?? $user->status,
                'user_type' => $request->user_type,
            ]);

            if ($user->user_type !== User::TYPE_RIDER) {
                $user->riderZones()->detach();
            } elseif ($request->has('zone_ids')) {
                $user->riderZones()->sync($request->input('zone_ids'));
            }

            DB::commit();

            $user->refresh();
            $user->load(['userDetail', 'userCredential', 'riderZones:id,name']);
            $newValues = $user->toArray();
            if (isset($newValues['user_credential'])) {
                $newValues['user_credential'] = array_diff_key($newValues['user_credential'], ['password_hash' => 1]);
            }

            ActivityLog::log(
                'updated',
                "User updated: {$user->userDetail->email} (type: {$user->user_type})",
                $user,
                $oldValues,
                $newValues
            );

            // Redirect based on current user's role
            $redirectRoute = $currentUser->user_type === 'admin' 
                ? 'dashboard.admin.users.index' 
                : 'dashboard.super-admin.users.index';

            return redirect()->route($redirectRoute)
                ->with('success', 'User updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()
                ->withErrors(['error' => 'Failed to update user. Please try again.'])
                ->withInput();
        }
    }

    /**
     * Update the authenticated mobile user's profile.
     */
    public function updateMobile(Request $request)
    {
        $user = auth()->user();
        $user->load(['userDetail', 'userCredential']);

        $request->validate([
            'first_name' => 'nullable|string|max:100',
            'middle_name' => 'nullable|string|max:100',
            'last_name' => 'nullable|string|max:100',
            'email' => 'nullable|string|email|max:255|unique:user_details,email,' . $user->user_detail_id,
            'mobile_number' => 'nullable|string|max:20',
            'shipping_address' => 'nullable|string',
            'profile_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
            'profile_image_url' => 'nullable|url|max:255',
            'username' => 'nullable|string|max:100|unique:user_credentials,username,' . $user->user_credential_id,
        ]);

        $newStoredPath = null;
        $previousImageUrl = $user->userDetail->profile_image_url ?? null;

        try {
            DB::beginTransaction();

            // Update UserDetail - only update fields that are provided
            $userDetailData = [];
            if ($request->filled('first_name')) {
                $userDetailData['first_name'] = $request->first_name;
            }
            if ($request->filled('middle_name')) {
                $userDetailData['middle_name'] = $request->middle_name;
            }
            if ($request->filled('last_name')) {
                $userDetailData['last_name'] = $request->last_name;
            }
            if ($request->filled('email')) {
                $userDetailData['email'] = $request->email;
            }
            if ($request->has('mobile_number')) {
                $userDetailData['mobile_number'] = $request->mobile_number;
            }
            if ($request->has('shipping_address')) {
                $userDetailData['shipping_address'] = $request->shipping_address;
            }

            if ($request->hasFile('profile_image')) {
                $newStoredPath = $request->file('profile_image')->store('profile-images', 'public');
                $userDetailData['profile_image_url'] = PublicStorage::url($newStoredPath);
            } elseif ($request->filled('profile_image_url')) {
                $userDetailData['profile_image_url'] = $request->profile_image_url;
            }

            if (!empty($userDetailData)) {
                $user->userDetail->update($userDetailData);
            }

            // Update UserCredential - only update username if provided
            if ($request->filled('username')) {
                $user->userCredential->update([
                    'username' => $request->username,
                ]);
            }

            DB::commit();

            if (
                array_key_exists('profile_image_url', $userDetailData)
                && $userDetailData['profile_image_url'] !== $previousImageUrl
            ) {
                $this->deleteLocalProfileImage($previousImageUrl);
            }

            // Reload user with updated relationships
            $user->refresh();
            $user->load(['userDetail', 'userCredential']);

            return response()->json([
                'message' => 'Profile updated successfully.',
                'user' => $user
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();

            if ($newStoredPath) {
                Storage::disk('public')->delete($newStoredPath);
            }

            return response()->json([
                'message' => 'Failed to update profile.',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Delete a previously stored local profile image. Remote URLs are left intact.
     */
    private function deleteLocalProfileImage(?string $url): void
    {
        if (! $url) {
            return;
        }

        $storagePath = PublicStorage::relativePath($url);
        if (! is_string($storagePath) || $storagePath === '') {
            return;
        }

        if (Storage::disk('public')->exists($storagePath)) {
            Storage::disk('public')->delete($storagePath);
        }
    }

    /**
     * Update the authenticated mobile user's password.
     */
    public function updatePasswordMobile(Request $request)
    {
        $user = auth()->user();
        $user->load('userCredential');

        $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:8|confirmed',
        ]);
        // Verify current password
        if (!Hash::check($request->current_password, $user->userCredential->password_hash)) {
            return response()->json([
                'message' => 'Current password is incorrect.',
            ], 422);
        }

        try {
            // Update password
            $user->userCredential->update([
                'password_hash' => Hash::make($request->new_password),
            ]);

            return response()->json([
                'message' => 'Password updated successfully.',
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update password.',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Show the authenticated user's profile page.
     */
    public function showProfile()
    {
        $user = auth()->user();
        $user->load(['userDetail', 'userCredential']);

        return Inertia::render('Dashboard/Profile', [
            'profileData' => [
                'id' => $user->id,
                'first_name' => $user->userDetail->first_name ?? '',
                'middle_name' => $user->userDetail->middle_name ?? '',
                'last_name' => $user->userDetail->last_name ?? '',
                'email' => $user->userDetail->email ?? '',
                'mobile_number' => $user->userDetail->mobile_number ?? '',
                'shipping_address' => $user->userDetail->shipping_address ?? '',
                'profile_image_url' => $user->userDetail->profile_image_url ?? '',
                'username' => $user->userCredential->username ?? '',
                'user_type' => $user->user_type,
                'status' => $user->status,
                'created_at' => $user->created_at->format('Y-m-d H:i:s'),
            ],
        ]);
    }

    /**
     * Update the authenticated user's profile.
     */
    public function updateProfile(Request $request)
    {
        $user = auth()->user();
        $user->load(['userDetail', 'userCredential']);

        $request->validate([
            'first_name' => 'required|string|max:100',
            'middle_name' => 'nullable|string|max:100',
            'last_name' => 'required|string|max:100',
            'email' => 'required|string|email|max:255|unique:user_details,email,' . $user->user_detail_id,
            'mobile_number' => 'nullable|string|max:20',
            'shipping_address' => 'nullable|string|max:500',
            'username' => 'nullable|string|max:100|unique:user_credentials,username,' . $user->user_credential_id,
        ]);

        try {
            DB::beginTransaction();

            // Update UserDetail
            $user->userDetail->update([
                'first_name' => $request->first_name,
                'middle_name' => $request->middle_name ?? null,
                'last_name' => $request->last_name,
                'email' => $request->email,
                'mobile_number' => $request->mobile_number ?? null,
                'shipping_address' => $request->shipping_address ?? null,
            ]);

            // Update UserCredential username if provided
            if ($request->filled('username')) {
                $user->userCredential->update([
                    'username' => $request->username,
                ]);
            }

            DB::commit();

            return redirect()->route('profile.show')
                ->with('success', 'Profile updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()
                ->withErrors(['error' => 'Failed to update profile. Please try again.'])
                ->withInput();
        }
    }

    /**
     * Show the settings page.
     */
    public function showSettings(Request $request)
    {
        $user = auth()->user();
        $user->load(['userDetail', 'userCredential']);

        $lastLogin = $user->userCredential?->last_login;
        $sessionLoginTime = $request->session()->get('login_time');

        return Inertia::render('Dashboard/Settings', [
            'userData' => [
                'id' => $user->id,
                'email' => $user->userDetail->email ?? '',
                'username' => $user->userCredential->username ?? '',
                'user_type' => $user->user_type,
                'last_login' => $this->toIso8601($lastLogin),
                'session_login_time' => $this->toIso8601($sessionLoginTime) ?? $this->toIso8601($lastLogin),
            ],
        ]);
    }

    /**
     * Convert a timestamp to an ISO-8601 string the browser can localize.
     */
    private function toIso8601(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Carbon::parse($value)->toIso8601String();
    }

    /**
     * Update the authenticated user's password.
     */
    public function updatePassword(Request $request)
    {
        $user = auth()->user();
        $user->load('userCredential');

        $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:6|confirmed',
        ]);

        // Verify current password
        if (!Hash::check($request->current_password, $user->userCredential->password_hash)) {
            return redirect()->back()
                ->withErrors(['current_password' => 'Current password is incorrect.']);
        }

        try {
            $user->userCredential->update([
                'password_hash' => Hash::make($request->password),
            ]);

            return redirect()->route('settings.show')
                ->with('success', 'Password updated successfully.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->withErrors(['error' => 'Failed to update password. Please try again.']);
        }
    }

    /**
     * Remove (deactivate) the specified user.
     */
    public function deactivate($id)
    {
        $currentUser = auth()->user();
        $user = User::with('userDetail')->findOrFail($id);

        // If current user is Admin, ensure they can't deactivate Admin or Super Admin users
        if ($currentUser->user_type === 'admin') {
            if (in_array($user->user_type, ['admin', 'super_admin'])) {
                return redirect()->back()
                    ->withErrors(['error' => 'You do not have permission to deactivate this user.']);
            }
        }

        try {
            $user->update([
                'status' => 'inactive',
            ]);

            ActivityLog::log(
                'deactivated',
                'User deactivated: ' . ($user->userDetail->email ?? "ID {$user->id}"),
                $user,
                $user->load('userDetail')->toArray(),
                null
            );

            // Redirect based on current user's role
            $redirectRoute = $currentUser->user_type === 'admin' 
                ? 'dashboard.admin.users.index' 
                : 'dashboard.super-admin.users.index';

            return redirect()->route($redirectRoute)
                ->with('success', 'User deactivated successfully.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->withErrors(['error' => 'Failed to deactivate user. Please try again.']);
        }
    }
}

