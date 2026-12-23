<?php

namespace App\Http\Controllers\Facility;

use App\Models\Society;
use App\Models\User;
use App\Services\AmenityBookingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

trait FacilityContextTrait
{
    protected string $routePrefix = 'admin.facility';
    protected string $layout = 'admin.layouts.app';

    public const FACILITY_MODULES = [
        'facility_dashboard',
        'facility_building',
        'facility_asset',
        'facility_checklist',
        'preventive_maintenance',
        'work_order',
    ];

    protected function resolveFacilityContext(Request $request): array
    {
        $user = auth()->user();
        $isSuperAdmin = $user->role === 'super_admin';
        $userSocietyId = AmenityBookingService::getUserSocietyId($user);

        if ($isSuperAdmin) {
            $societies = Society::orderBy('name')->get();
            $societyId = $request->filled('society_id')
                ? (int) $request->input('society_id')
                : ($userSocietyId ?: null);
        } else {
            if (!$this->canAccessMemberFacility($user)) {
                abort(403, 'Unauthorized to access Facility Management.');
            }
            $societies = Society::where('id', $userSocietyId)->get();
            $societyId = $userSocietyId;
            if (!$societyId) {
                abort(403, 'You are not assigned to any society.');
            }
        }

        return [
            'user'         => $user,
            'isSuperAdmin' => $isSuperAdmin,
            'societyId'    => $societyId,
            'societies'    => $societies,
            'routePrefix'  => $this->routePrefix,
            'layout'       => $this->layout,
        ];
    }

    protected function canAccessMemberFacility(User $user): bool
    {
        if ($user->role === 'super_admin' || has_permission('resident_index')) {
            return true;
        }

        return DB::table('permission_user')
            ->join('permissions', 'permissions.id', '=', 'permission_user.permission_id')
            ->where('permission_user.user_id', $user->id)
            ->whereIn('permissions.module', self::FACILITY_MODULES)
            ->exists();
    }

    /**
     * Enforce granular permission checks for non-super-admin users.
     * Supports legacy society admins who only have `resident_index` and no granular facility module permissions yet.
     */
    protected function requireFacilityPermission(array $ctx, string|array $permissions): void
    {
        if ($ctx['isSuperAdmin']) {
            return;
        }

        $codes = (array) $permissions;
        foreach ($codes as $code) {
            if (has_permission($code)) {
                return;
            }
        }

        $hasAnyFacilityPerm = DB::table('permission_user')
            ->join('permissions', 'permissions.id', '=', 'permission_user.permission_id')
            ->where('permission_user.user_id', $ctx['user']->id)
            ->whereIn('permissions.module', self::FACILITY_MODULES)
            ->exists();

        if (!$hasAnyFacilityPerm && has_permission('resident_index')) {
            return;
        }

        abort(403, 'Unauthorized: missing required facility permission.');
    }

    protected function authorizeSocietyRecord(int $recordSocietyId, array $ctx): void
    {
        if (!$ctx['isSuperAdmin'] && (int) $recordSocietyId !== (int) $ctx['societyId']) {
            abort(403, 'Unauthorized to access another society\'s facility records.');
        }
    }

    protected function staffUsersForSociety(?int $societyId)
    {
        return User::where('is_active', true)
            ->where(function ($dq) {
                if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'deleted_at')) {
                    $dq->whereNull('deleted_at');
                }
            })
            ->whereIn('role', ['labor', 'employee', 'guard', 'resident', 'super_admin'])
            ->where(function ($q) use ($societyId) {
                if ($societyId) {
                    $q->where('user_society_id', $societyId);
                    if (\Illuminate\Support\Facades\Schema::hasTable('user_details')) {
                        $q->orWhereHas('details', fn($dq) => $dq->where('society_id', $societyId));
                    }
                    if (\Illuminate\Support\Facades\Schema::hasTable('resident_assignments')) {
                        $q->orWhereHas('residentAssignment', fn($rq) => $rq->where('society_id', $societyId));
                    }
                    if (\Illuminate\Support\Facades\Schema::hasTable('employees') && \Illuminate\Support\Facades\Schema::hasTable('flats')) {
                        $q->orWhereHas('employee.flat', fn($fq) => $fq->where('society_id', $societyId));
                    }
                }
                $q->orWhere('role', 'super_admin');
            })
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'phone']);
    }
}
