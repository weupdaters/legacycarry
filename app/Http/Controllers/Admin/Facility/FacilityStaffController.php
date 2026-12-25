<?php

namespace App\Http\Controllers\Admin\Facility;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Facility\FacilityContextTrait;
use App\Models\Permission;
use App\Models\ResidentAssign;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class FacilityStaffController extends Controller
{
    use FacilityContextTrait;

    public const PRESET_ROLES = [
        'technician' => [
            'label' => 'Maintenance Technician / Staff',
            'role'  => 'labor',
            'codes' => [
                'facility_asset_index',
                'facility_asset_show',
                'facility_checklist_index',
                'facility_checklist_show',
                'facility_checklist_submit',
                'facility_work_order_index',
                'facility_work_order_show',
                'facility_work_order_create',
                'facility_work_order_execute',
            ],
        ],
        'manager' => [
            'label' => 'Facility Manager (Society Admin)',
            'role'  => 'resident',
            'codes' => [
                'facility_building_index', 'facility_building_show', 'facility_building_create', 'facility_building_edit',
                'facility_asset_index', 'facility_asset_show', 'facility_asset_create', 'facility_asset_edit',
                'facility_checklist_index', 'facility_checklist_show', 'facility_checklist_create', 'facility_checklist_edit', 'facility_checklist_submit',
                'facility_pm_index', 'facility_pm_show', 'facility_pm_create', 'facility_pm_edit', 'facility_pm_complete',
                'facility_work_order_index', 'facility_work_order_show', 'facility_work_order_create', 'facility_work_order_edit', 'facility_work_order_assign', 'facility_work_order_execute', 'facility_work_order_verify',
                'facility_reports_view', 'facility_reports_export',
            ],
        ],
        'guard' => [
            'label' => 'Security Guard (Gate + Asset QR Check)',
            'role'  => 'guard',
            'codes' => [
                'facility_asset_show',
            ],
        ],
    ];

    public function index(Request $request)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['facility_work_order_assign', 'facility_building_create', 'facility_asset_create']);
        $societyId = $ctx['societyId'];

        $staffUsers = $this->staffUsersForSociety($societyId)
            ->reject(fn($u) => $u->role === 'super_admin' && !$ctx['isSuperAdmin']);

        return view('facility.staff.index', array_merge($ctx, [
            'staffUsers'  => $staffUsers,
            'presetRoles' => self::PRESET_ROLES,
        ]));
    }

    public function lookupByPhone(Request $request): JsonResponse
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['facility_work_order_assign', 'facility_building_create', 'facility_asset_create']);

        $digits = preg_replace('/[^0-9]/', '', (string) $request->query('phone', ''));
        if (strlen($digits) < 6) {
            return response()->json(['found' => false, 'message' => 'Enter at least 6 digits.']);
        }

        $user = User::where('phone', $digits)
            ->orWhere('phone', 'LIKE', '%' . substr($digits, -10))
            ->first();

        if (!$user) {
            return response()->json(['found' => false]);
        }

        return response()->json([
            'found' => true,
            'user'  => [
                'id'              => $user->id,
                'name'            => $user->name,
                'phone'           => $user->phone,
                'email'           => $user->email,
                'role'            => $user->role,
                'user_society_id' => $user->user_society_id,
            ],
        ]);
    }

    public function store(Request $request)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['facility_work_order_assign', 'facility_building_create', 'facility_asset_create']);

        $validated = $request->validate([
            'society_id'  => $ctx['isSuperAdmin'] ? 'required|exists:societies,id' : 'nullable',
            'phone'       => 'required|string|max:20',
            'name'        => 'nullable|string|max:150',
            'email'       => 'nullable|email|max:150',
            'role'        => 'required|in:labor,employee,guard,resident',
            'preset_role' => 'nullable|in:' . implode(',', array_keys(self::PRESET_ROLES)),
        ]);

        $targetSocietyId = $ctx['isSuperAdmin']
            ? (int) $validated['society_id']
            : (int) $ctx['societyId'];

        if (!$targetSocietyId) {
            return back()->withInput()->with('error', 'Please select a society first.');
        }

        $phoneDigits = preg_replace('/[^0-9]/', '', $validated['phone']);
        if (strlen($phoneDigits) < 10) {
            return back()->withInput()->with('error', 'Please enter a valid 10-digit phone number.');
        }

        $targetRole = $validated['role'];
        if (!empty($validated['preset_role'])) {
            $targetRole = self::PRESET_ROLES[$validated['preset_role']]['role'];
        }

        $user = DB::transaction(function () use ($validated, $phoneDigits, $targetSocietyId, $targetRole, $ctx) {
            $existing = User::where('phone', $phoneDigits)
                ->orWhere('phone', substr($phoneDigits, -10))
                ->first();

            if ($existing) {
                if ($existing->role === 'super_admin' && !$ctx['isSuperAdmin']) {
                    abort(403, 'Cannot modify Super Admin user.');
                }

                $existing->update([
                    'name'            => !empty($validated['name']) ? trim($validated['name']) : $existing->name,
                    'role'            => $targetRole,
                    'user_society_id' => $targetSocietyId,
                    'is_active'       => true,
                ]);
                $user = $existing;
            } else {
                if (empty($validated['name'])) {
                    throw new \InvalidArgumentException('Name is required when creating a new user account.');
                }

                $user = User::create([
                    'name'            => trim($validated['name']),
                    'phone'           => substr($phoneDigits, -10),
                    'email'           => !empty($validated['email']) ? trim($validated['email']) : null,
                    'password'        => Hash::make(Str::random(24)),
                    'role'            => $targetRole,
                    'user_society_id' => $targetSocietyId,
                    'is_active'       => true,
                ]);
            }

            if ($targetRole === 'resident' && class_exists(ResidentAssign::class)) {
                ResidentAssign::firstOrCreate(
                    ['user_id' => $user->id, 'society_id' => $targetSocietyId],
                    ['status' => 1]
                );
            }

            if (!empty($validated['preset_role'])) {
                $codes = self::PRESET_ROLES[$validated['preset_role']]['codes'];
                $permIds = Permission::whereIn('permission_code', $codes)
                    ->orWhereIn('name', $codes)
                    ->pluck('id')
                    ->all();

                if (!empty($permIds)) {
                    UserPermission::where('user_id', $user->id)->delete();
                    foreach ($permIds as $pid) {
                        UserPermission::create([
                            'user_id'       => $user->id,
                            'permission_id' => $pid,
                        ]);
                    }
                }
            }

            return $user;
        });

        return back()->with('success', "{$user->name} ({$user->phone}) linked to society as {$user->role}.");
    }
}
