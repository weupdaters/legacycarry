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
        return $user->role === 'super_admin'
            || has_permission('facility_index')
            || has_permission('facility_building_manage')
            || has_permission('facility_asset_manage')
            || has_permission('facility_checklist_manage')
            || has_permission('facility_checklist_submit')
            || has_permission('facility_pm_manage')
            || has_permission('facility_work_order_manage')
            || has_permission('facility_work_order_execute')
            || has_permission('facility_reports')
            || has_permission('resident_index');
    }

    /**
     * Enforce granular permission checks for non-super-admin users.
     * Supports legacy society admins who only have `resident_index` and no granular `facility_*` permissions yet.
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
            ->where('permissions.module', 'facility')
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
        return User::where(function ($q) use ($societyId) {
            if ($societyId) {
                $q->where('user_society_id', $societyId)
                  ->orWhereHas('residentAssignment', fn($rq) => $rq->where('society_id', $societyId));
            }
            $q->orWhere('role', 'super_admin');
        })->orderBy('name')->get(['id', 'name', 'role', 'phone']);
    }
}
