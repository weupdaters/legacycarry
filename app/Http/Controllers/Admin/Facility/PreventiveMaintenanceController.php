<?php

namespace App\Http\Controllers\Admin\Facility;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Facility\FacilityContextTrait;
use App\Models\FacilityAsset;
use App\Models\PreventiveMaintenance;
use App\Services\FacilityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class PreventiveMaintenanceController extends Controller
{
    use FacilityContextTrait;

    public function __construct(protected FacilityService $facilityService)
    {
    }

    public function index(Request $request)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['preventive_maintenance_index', 'preventive_maintenance_show']);
        $societyId = $ctx['societyId'];

        $this->facilityService->syncPreventiveMaintenanceStatuses($societyId);

        $schedules = PreventiveMaintenance::with(['society', 'asset.building', 'assignee'])
            ->when($societyId, fn($q) => $q->where('society_id', $societyId))
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->when($request->filled('maintenance_type'), fn($q) => $q->where('maintenance_type', $request->maintenance_type))
            ->orderBy('next_due_date')
            ->paginate(15)
            ->withQueryString();

        $assets = FacilityAsset::when($societyId, fn($q) => $q->where('society_id', $societyId))
            ->orderBy('name')
            ->get(['id', 'society_id', 'building_id', 'name', 'asset_code']);

        $buildings = \App\Models\FacilityBuilding::when($societyId, fn($q) => $q->where('society_id', $societyId))
            ->orderBy('name')
            ->get(['id', 'society_id', 'name']);

        $staffUsers = $this->staffUsersForSociety($societyId);

        return view('facility.preventive.index', array_merge($ctx, [
            'schedules'        => $schedules,
            'assets'           => $assets,
            'buildings'        => $buildings,
            'staffUsers'       => $staffUsers,
            'maintenanceTypes' => PreventiveMaintenance::TYPES,
        ]));
    }

    public function store(Request $request)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'preventive_maintenance_create');

        $validated = $request->validate([
            'asset_id'             => 'required|exists:facility_assets,id',
            'title'                => 'required|string|max:200',
            'description'          => 'nullable|string|max:1000',
            'maintenance_type'     => 'required|in:' . implode(',', array_keys(PreventiveMaintenance::TYPES)),
            'frequency_days'       => 'required|integer|min:1|max:3650',
            'last_service_date'    => 'nullable|date',
            'next_due_date'        => 'required|date',
            'reminder_days_before' => 'nullable|integer|min:0|max:90',
            'vendor_name'          => 'nullable|string|max:150',
            'vendor_phone'         => 'nullable|string|max:40',
            'assigned_to'          => 'nullable|exists:users,id',
            'estimated_cost'       => 'nullable|numeric|min:0|max:' . FacilityService::MAX_COST,
        ]);

        $asset = FacilityAsset::findOrFail($validated['asset_id']);
        $this->authorizeSocietyRecord($asset->society_id, $ctx);

        if (!empty($validated['assigned_to'])) {
            $assignee = \App\Models\User::find($validated['assigned_to']);
            if (!FacilityService::isEligibleAssignee($assignee, (int) $asset->society_id)) {
                return back()->withInput()->with('error', 'Selected assignee must be an active staff or admin member of this society.');
            }
        }

        PreventiveMaintenance::create([
            'society_id'           => $asset->society_id,
            'asset_id'             => $asset->id,
            'title'                => $validated['title'],
            'description'          => $validated['description'] ?? null,
            'maintenance_type'     => $validated['maintenance_type'],
            'frequency_days'       => $validated['frequency_days'],
            'last_service_date'    => $validated['last_service_date'] ?? null,
            'next_due_date'        => $validated['next_due_date'],
            'reminder_days_before' => $validated['reminder_days_before'] ?? 7,
            'vendor_name'          => $validated['vendor_name'] ?? $asset->amc_vendor_name,
            'vendor_phone'         => $validated['vendor_phone'] ?? $asset->amc_vendor_phone,
            'assigned_to'          => $validated['assigned_to'] ?? null,
            'estimated_cost'       => $validated['estimated_cost'] ?? null,
            'status'               => 'scheduled',
        ]);

        $this->facilityService->syncPreventiveMaintenanceStatuses($asset->society_id);

        return back()->with('success', 'Preventive maintenance schedule created.');
    }

    public function update(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'preventive_maintenance_edit');
        $pm = PreventiveMaintenance::findOrFail($id);
        $this->authorizeSocietyRecord($pm->society_id, $ctx);

        $validated = $request->validate([
            'asset_id'             => 'required|exists:facility_assets,id',
            'title'                => 'required|string|max:200',
            'description'          => 'nullable|string|max:1000',
            'maintenance_type'     => 'required|in:' . implode(',', array_keys(PreventiveMaintenance::TYPES)),
            'frequency_days'       => 'required|integer|min:1|max:3650',
            'next_due_date'        => 'required|date',
            'reminder_days_before' => 'nullable|integer|min:0|max:90',
            'vendor_name'          => 'nullable|string|max:150',
            'vendor_phone'         => 'nullable|string|max:40',
            'assigned_to'          => 'nullable|exists:users,id',
            'estimated_cost'       => 'nullable|numeric|min:0|max:' . FacilityService::MAX_COST,
        ]);

        $asset = FacilityAsset::findOrFail($validated['asset_id']);
        $this->authorizeSocietyRecord($asset->society_id, $ctx);

        if (!empty($validated['assigned_to'])) {
            $assignee = \App\Models\User::find($validated['assigned_to']);
            if (!FacilityService::isEligibleAssignee($assignee, (int) $asset->society_id)) {
                return back()->withInput()->with('error', 'Selected assignee must be an active staff or admin member of this society.');
            }
        }

        $pm->update([
            'asset_id'             => $asset->id,
            'title'                => $validated['title'],
            'description'          => $validated['description'] ?? null,
            'maintenance_type'     => $validated['maintenance_type'],
            'frequency_days'       => $validated['frequency_days'],
            'next_due_date'        => $validated['next_due_date'],
            'reminder_days_before' => $validated['reminder_days_before'] ?? 7,
            'vendor_name'          => $validated['vendor_name'] ?? null,
            'vendor_phone'         => $validated['vendor_phone'] ?? null,
            'assigned_to'          => $validated['assigned_to'] ?? null,
            'estimated_cost'       => $validated['estimated_cost'] ?? null,
        ]);

        $this->facilityService->syncPreventiveMaintenanceStatuses($pm->society_id);

        return back()->with('success', 'Preventive maintenance schedule updated.');
    }

    public function complete(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['preventive_maintenance_complete', 'preventive_maintenance_edit']);
        $pm = PreventiveMaintenance::with('asset')->findOrFail($id);
        $this->authorizeSocietyRecord($pm->society_id, $ctx);

        $validated = $request->validate([
            'service_date'   => 'nullable|date_format:Y-m-d',
            'actual_cost'    => 'nullable|numeric|min:0|max:' . FacilityService::MAX_COST,
            'notes'          => 'nullable|string|max:1000',
            'log_work_order' => 'nullable|boolean',
        ]);

        $this->facilityService->completePreventiveMaintenance($pm, $ctx['user'], array_merge($validated, [
            'log_work_order' => $request->boolean('log_work_order', true),
        ]));

        return back()->with('success', "PM service marked complete. Next due date updated to {$pm->fresh()->next_due_date->format('d M Y')}.");
    }

    public function destroy(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'preventive_maintenance_delete');
        $pm = PreventiveMaintenance::findOrFail($id);
        $this->authorizeSocietyRecord($pm->society_id, $ctx);

        $pm->delete();

        return back()->with('success', 'Schedule deleted.');
    }

    public function sendRemindersNow(Request $request)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['preventive_maintenance_remind', 'preventive_maintenance_edit']);
        $params = $ctx['societyId'] ? ['--society_id' => $ctx['societyId']] : [];
        Artisan::call('facility:send-pm-reminders', $params);

        return back()->with('success', trim(Artisan::output()) ?: 'Preventive maintenance reminders dispatched.');
    }
}
