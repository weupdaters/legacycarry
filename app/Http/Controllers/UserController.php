<?php

namespace App\Http\Controllers;

use App\Models\JobPost;
use App\Models\Society;
use App\Models\User;
use App\Models\UserDetail;
use App\Models\UserDocument;
use App\Models\UserPaymentMethod;
use App\Models\Vehicle;
use App\Services\FacilityService;
use App\Traits\SafeFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class UserController extends Controller
{
    use SafeFilter;


    public function Residents(Request $request)
    {
        if (!has_permission('resident_index')) {
            abort(403, 'Permission denied');
        }

        $residents = User::where('role', 'customer')
            ->with('details')

            // Global search
            ->when($request->search, function ($q) use ($request) {
                $q->where(function ($sub) use ($request) {
                    $sub->where('name', 'like', "%{$request->search}%")
                        ->orWhere('phone', 'like', "%{$request->search}%")
                        ->orWhere('email', 'like', "%{$request->search}%");
                });
            })

            // Verification status filter
            ->when($request->status, function ($q) use ($request) {
                $q->where('verification_status', $request->status);
            })

            ->paginate(10);

        if ($request->ajax()) {
            return view('member.residents.index', compact('residents'))->render();
        }



        return view('member.residents.index', compact('residents'));
    }


    public function editResident($id)
    {
        if (!has_permission('resident_edit')) {
            abort(403, 'Permission denied');
        }

        $user = User::with('details')->findOrFail($id);
        return view('member.residents.edit', compact('user'));
    }

    public function updateResident(Request $request, $id)
    {
        if (!has_permission('resident_update')) {
            abort(403);
        }

        $user = User::findOrFail($id);

        // ---------------------
        // 1) VALIDATION
        // ---------------------
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email',
            'phone' => 'nullable|string|max:20',
            'is_active' => 'required|boolean',

            // Avatar upload
            'avatar' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',

            // Details
            'details.full_name' => 'nullable|string|max:255',
            'details.gender' => 'nullable|string',
            'details.date_of_birth' => 'nullable|date',
            'details.address' => 'nullable|string',
            'details.occupation' => 'nullable|string',
            'details.marital_status' => 'nullable|string',

            // Society + Flat
            'details.society_id' => 'nullable|exists:societies,id',
            'details.flat.building_no' => 'nullable|string|max:50',
            'details.flat.owner_name' => 'nullable|string|max:255',
            'details.flat.status' => 'nullable|string|max:255',

            // Emergency
            'details.emergency_contact_name' => 'nullable|string|max:255',
            'details.emergency_contact_phone' => 'nullable|string|max:20',
        ]);

        // ---------------------
        // 2) UPDATE USER FIELDS
        // ---------------------
        $user->name = $request->name;
        $user->email = $request->email;
        $user->phone = $request->phone;
        $user->is_active = $request->is_active;

        // ---------------------
        // 3) HANDLE AVATAR UPLOAD
        // ---------------------
        if ($request->hasFile('avatar')) {
            // delete old avatar
            if ($user->avatar && file_exists(public_path('storage/' . $user->avatar))) {
                unlink(public_path('storage/' . $user->avatar));
            }

            $path = $request->file('avatar')->store('avatars', 'public');
            $user->avatar = $path;
        }

        $user->save();

        // ---------------------
        // 4) UPDATE USER DETAILS (JSON or separate table)
        // ---------------------

        // If you store details inside "details" JSON column on users table:
        if (property_exists($user, 'details')) {
            $details = $user->details ?? [];
            $newDetails = $request->input('details', []);

            // Merge old + new details
            $details = array_replace_recursive($details, $newDetails);

            $user->details = $details;
            $user->save();
        }

        // If details, flat, society are separate models (optional)
        if ($user->details) {
            $user->details->update($request->input('details', []));
        }

        return redirect()
            ->route('member.residents.index', $user->id)
            ->with('success', 'Resident updated successfully!');
    }


    public function Employees(Request $request)
    {
        if (!has_permission('service_provider_index')) {
            abort(403, 'Permission denied');
        }

        $societyId = (int) (function_exists('getSocietyId') ? getSocietyId() : 0);
        if (!$societyId && auth()->user()?->role !== 'super_admin') {
            abort(403, 'Society assignment required.');
        }

        $query = User::where('role', 'labor')
            ->when($societyId, function ($q) use ($societyId) {
                $q->where(function ($sq) use ($societyId) {
                    $sq->where('user_society_id', $societyId)
                        ->orWhereHas('employee.flat', fn ($fq) => $fq->where('society_id', $societyId))
                        ->orWhereHas('details', fn ($dq) => $dq->where('society_id', $societyId));
                });
            })
            ->with(['employee.flat', 'society'])
            ->when($request->search, function ($q) use ($request) {
                $q->where(function ($sub) use ($request) {
                    $sub->where('name', 'like', "%{$request->search}%")
                        ->orWhere('phone', 'like', "%{$request->search}%")
                        ->orWhere('email', 'like', "%{$request->search}%");
                });
            })
            ->when(
                $request->status,
                fn ($q) =>
                $q->where('verification_status', $request->status)
            )
            ->when($request->availability, function ($q) use ($request) {
                $q->whereHas(
                    'employee',
                    fn ($e) =>
                    $e->where('availability', $request->availability)
                );
            })
            ->when($request->experience, function ($q) use ($request) {
                $q->whereHas(
                    'employee',
                    fn ($e) =>
                    $e->where('experience_years', '>=', $request->experience)
                );
            })
            ->when($request->min_rate, function ($q) use ($request) {
                $q->whereHas(
                    'employee',
                    fn ($e) =>
                    $e->where('hourly_rate', '>=', $request->min_rate)
                );
            })
            ->when($request->max_rate, function ($q) use ($request) {
                $q->whereHas(
                    'employee',
                    fn ($e) =>
                    $e->where('hourly_rate', '<=', $request->max_rate)
                );
            });

        $employers = $query->withCount([
            'jobs as pending_jobs_count' => fn ($q) => $q->where('status', 'pending'),
            'jobs as active_jobs_count' => fn ($q) => $q->where('status', 'active'),
            'jobs as completed_jobs_count' => fn ($q) => $q->where('status', 'completed'),
        ])
        ->latest('id')
        ->paginate(10);

        // ✅ If AJAX → return ONLY table HTML, not whole page
        if ($request->ajax()) {
            return view('member.employers.index', compact('employers'))
                    ->renderSections()['table'];
        }

        return view('member.employers.index', compact('employers'));
    }


    public function viewEmployees($id)
    {
        if (!has_permission('service_provider_show')) {
            abort(403, 'Permission denied');
        }

        $societyId = optional(auth()->user()->details)->society_id;

        $user = User::with('employee')
                ->where('id', $id)
                ->whereHas('employee', function ($q) use ($societyId) {
                    $q->where('society_id', $societyId);
                })
                ->firstOrFail();

        // Jobs created by user
        $jobs = JobPost::where('user_id', $id)->latest()->get();

        $payments = UserPaymentMethod::where('user_id', $user->id)->get();

        $documents = UserDocument::where('user_id', $user->id)->get();

        return view('member.employers.view', compact('user', 'jobs', 'payments', 'documents'));
    }

    public function editEmployees($id)
    {
        if (!has_permission('service_provider_edit')) {
            abort(403, 'Permission denied');
        }

        $user = $this->findSocietyScopedUser((int) $id, ['labor', 'employee']);
        $user->loadMissing('employee');
        return view('member.employers.edit', compact('user'));
    }

    /**
     * Resolve a society-scoped target user and block cross-society, super_admin, or self actions.
     */
    protected function findSocietyScopedUser(int $id, array $allowedRoles = ['customer', 'resident', 'labor', 'employee', 'guard']): User
    {
        $caller = auth()->user();
        if ($caller && (int) $caller->id === $id) {
            abort(403, 'You cannot perform this action on your own account.');
        }

        $target = User::findOrFail($id);
        if ($target->role === 'super_admin' || (!empty($allowedRoles) && !in_array($target->role, $allowedRoles, true))) {
            abort(403, 'Unauthorized target user role.');
        }

        if ($caller && $caller->role !== 'super_admin') {
            $societyId = (int) (FacilityService::resolveSocietyId($caller) ?: (function_exists('getSocietyId') ? getSocietyId() : 0));
            if (!$societyId || !FacilityService::userBelongsToSociety($target, $societyId)) {
                abort(403, 'Unauthorized access to a user outside your society.');
            }
        }

        return $target;
    }

    public function updateEmployees(Request $request, $id)
    {
        // Similar to updateResident but for employees
    }




    public function create()
    {
        if (!has_permission('user_create')) {
            abort(403, 'Permission denied');
        }

        return view('member.users.create');
    }

    public function store(Request $request)
    {
        if (!has_permission('user_create')) {
            abort(403, 'Permission denied');
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:25',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:6|confirmed',
            'role' => 'required|in:labor,customer,guard,super_admin',
            'verification_status' => 'required|in:unverified,pending,verified,rejected',
            'aadhaar_number' => 'nullable|string|max:50',
            'avatar' => 'nullable|image|max:2048',
            'is_active' => 'required|boolean',
        ]);

        $avatarPath = null;
        if ($request->hasFile('avatar')) {
            $avatarPath = $request->file('avatar')->store('avatars', 'public');
        }

        User::create([
            'name' => $request->name,
            'phone' => $request->phone,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => $request->role,
            'verification_status' => $request->verification_status,
            'aadhaar_number' => $request->aadhaar_number,
            'avatar' => $avatarPath,
            'is_active' => $request->is_active,
        ]);

        return redirect()->route('member.users.index')->with('success', 'User added successfully!');
    }

    public function edit(User $user)
    {
        if (!has_permission('user_update')) {
            abort(403, 'Permission denied');
        }

        return view('users.edit', compact('user'));
    }

    public function update(Request $request, User $user)
    {
        if (!has_permission('user_update')) {
            abort(403, 'Permission denied');
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:25',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'password' => 'nullable|string|min:6|confirmed',
            'role' => 'required|in:labor,customer,guard,super_admin',
            'verification_status' => 'required|in:unverified,pending,verified,rejected',
            'aadhaar_number' => 'nullable|string|max:50',
            'avatar' => 'nullable|image|max:2048',
            'is_active' => 'required|boolean',
        ]);

        $avatarPath = $user->avatar;
        if ($request->hasFile('avatar')) {
            if ($user->avatar && Storage::disk('public')->exists($user->avatar)) {
                Storage::disk('public')->delete($user->avatar);
            }
            $avatarPath = $request->file('avatar')->store('avatars', 'public');
        }

        $user->update([
            'name' => $request->name,
            'phone' => $request->phone,
            'email' => $request->email,
            'password' => $request->password ? Hash::make($request->password) : $user->password,
            'role' => $request->role,
            'verification_status' => $request->verification_status,
            'aadhaar_number' => $request->aadhaar_number,
            'avatar' => $avatarPath,
            'is_active' => $request->is_active,
        ]);

        return redirect()->route('member.users.index')->with('success', 'User updated successfully!');
    }


    public function toggleBan($id)
    {
        if (!has_permission('user_update')) {
            abort(403, 'Permission denied');
        }

        $user = $this->findSocietyScopedUser((int) $id);

        $user->is_active = !$user->is_active;
        $user->save();

        return back()->with('success', 'User status updated!');
    }

    public function viewResident($id)
    {
        if (!has_permission('resident_show')) {
            abort(403, 'Permission denied');
        }

        $user = $this->findSocietyScopedUser((int) $id, ['customer', 'resident']);
        $user->loadMissing(['details', 'details.society', 'details.flat']);
        // dd($user);

        // Jobs created by user
        $jobs = JobPost::where('user_id', $id)->latest()->get();

        $payments = UserPaymentMethod::where('user_id', $user->id)->get();

        $documents = UserDocument::where('user_id', $user->id)->get();

        return view('member.residents.view', compact('user', 'jobs', 'payments', 'documents'));
    }


    public function destroy($id)
    {
        if (!has_permission('user_update')) {
            abort(403, 'Permission denied');
        }

        $user = $this->findSocietyScopedUser((int) $id);
        $user->delete();

        return back()->with('success', 'User deleted successfully!');
    }

    public function updateVerification(Request $request, $id)
    {
        if (!has_permission('user_update')) {
            abort(403, 'Permission denied');
        }

        // Validate allowed values
        $request->validate([
            'verification_status' => 'required|in:unverified,pending,verified,rejected',
        ]);

        // Find user/employee within caller's society
        $user = $this->findSocietyScopedUser((int) $id);

        // Update field
        $user->verification_status = $request->verification_status;
        $user->save();

        // Return back with success message
        return back()->with('success', 'Verification status updated successfully.');
    }

    public function updateStatus(Request $request, $id)
    {
        if (!has_permission('user_update')) {
            abort(403, 'Permission denied');
        }

        $request->validate([
            'status' => 'required|in:pending,approved,rejected',
            'remarks' => 'nullable|string|max:255',
        ]);

        $doc = UserDocument::findOrFail($id);
        $this->findSocietyScopedUser((int) $doc->user_id);

        $doc->status = $request->status;
        $doc->remarks = $request->remarks;
        $doc->save();

        return back()->with('success', 'Document status updated successfully.');
    }

    public function Guards(Request $request)
    {
        if (!has_permission('guard_index')) {
            abort(403, 'Permission denied');
        }

        $guards = User::where('role', 'guard')
            ->with('details')

            ->when($request->search, function ($q) use ($request) {
                $q->where(function ($sub) use ($request) {
                    $sub->where('name', 'like', "%{$request->search}%")
                        ->orWhere('phone', 'like', "%{$request->search}%")
                        ->orWhere('email', 'like', "%{$request->search}%");
                });
            })

            ->when($request->status, function ($q) use ($request) {
                $activeValue = $request->status === 'Active' ? 1 : 0;
                $q->where('is_active', $activeValue);
            })

            ->paginate(10);

        if ($request->ajax()) {
            return view('member.guards.index', compact('guards'))->renderSections()['table'];
        }

        return view('member.guards.index', compact('guards'));
    }



    public function editGuard($id)
    {
        if (!has_permission('guard_update')) {
            abort(403, 'Permission denied');
        }

        $user = User::with('details')->findOrFail($id);
        return view('member.guards.edit', compact('user'));
    }

    public function destroyGuard($id)
    {
        if (!has_permission('guard_update')) {
            abort(403, 'Permission denied');
        }

        return $this->destroy($id);
    }


    public function toggleBanGuard($id)
    {
        if (!has_permission('guard_update')) {
            abort(403, 'Permission denied');
        }

        return $this->toggleBan($id);
    }





}
