<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AssetChecklist;
use App\Models\AssetChecklistLog;
use App\Models\FacilityAsset;
use App\Models\FacilityBuilding;
use App\Models\PreventiveMaintenance;
use App\Models\WorkOrder;
use App\Services\AmenityBookingService;
use App\Services\FacilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

class FacilityApiController extends Controller
{
    public function __construct(protected FacilityService $facilityService)
    {
    }

    protected function resolveUserSociety(Request $request): ?int
    {
        $user = auth()->user();
        if ($user->role === 'super_admin' && $request->filled('society_id')) {
            return (int) $request->input('society_id');
        }

        return AmenityBookingService::getUserSocietyId($user) ?: (function_exists('getSocietyId') ? getSocietyId() : null);
    }

    protected function ensureSameSociety(int $recordSocietyId, ?int $userSocietyId): ?JsonResponse
    {
        $user = auth()->user();
        if ($user->role === 'super_admin') {
            return null;
        }
        if (!$userSocietyId || (int) $recordSocietyId !== (int) $userSocietyId) {
            return response()->json([
                'success' => false,
                'status'  => false,
                'message' => 'Unauthorized access to another society\'s facility record.',
            ], 403);
        }

        return null;
    }

    protected function ensureRoleOrPermission(array $allowedRoles = [], array $allowedPermissions = [], string $message = 'Unauthorized for this facility action.'): ?JsonResponse
    {
        $user = auth()->user();
        if (!$user) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Unauthenticated.'], 401);
        }

        if ($user->role === 'super_admin') {
            return null;
        }

        if (!empty($allowedRoles) && in_array($user->role, $allowedRoles, true)) {
            return null;
        }

        foreach ($allowedPermissions as $perm) {
            if (function_exists('has_permission') && has_permission($perm)) {
                return null;
            }
        }

        return response()->json([
            'success' => false,
            'status'  => false,
            'message' => $message,
        ], 403);
    }

    /**
     * GET /api/v1/facility/buildings
     */
    public function buildings(Request $request): JsonResponse
    {
        $societyId = $this->resolveUserSociety($request);
        if (!$societyId) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Society not assigned.'], 400);
        }

        $buildings = FacilityBuilding::with(['locations' => fn($q) => $q->where('status', 'active')->orderBy('name')])
            ->where('society_id', $societyId)
            ->where('status', 'active')
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'status'  => true,
            'message' => 'Buildings fetched successfully.',
            'data'    => $buildings,
        ]);
    }

    /**
     * GET /api/v1/facility/assets
     */
    public function assets(Request $request): JsonResponse
    {
        $societyId = $this->resolveUserSociety($request);
        if (!$societyId) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Society not assigned.'], 400);
        }

        $assets = FacilityAsset::with(['building:id,name,code', 'location:id,name,floor_number'])
            ->where('society_id', $societyId)
            ->when($request->filled('building_id'), fn($q) => $q->where('building_id', $request->building_id))
            ->when($request->filled('category'), fn($q) => $q->where('category', $request->category))
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->when($request->filled('search'), function ($q) use ($request) {
                $s = trim($request->search);
                $q->where(function ($sq) use ($s) {
                    $sq->where('name', 'LIKE', "%{$s}%")
                       ->orWhere('asset_code', 'LIKE', "%{$s}%");
                });
            })
            ->orderBy('name')
            ->paginate(20);

        return response()->json([
            'success'    => true,
            'status'     => true,
            'message'    => 'Assets fetched successfully.',
            'data'       => $assets->items(),
            'pagination' => [
                'current_page' => $assets->currentPage(),
                'last_page'    => $assets->lastPage(),
                'per_page'     => $assets->perPage(),
                'total'        => $assets->total(),
            ],
        ]);
    }

    /**
     * POST /api/v1/facility/assets/scan
     */
    public function scanAsset(Request $request): JsonResponse
    {
        if ($err = $this->ensureRoleOrPermission(['employee', 'labor', 'guard'], ['facility_checklist_submit', 'facility_checklist_index', 'facility_asset_show', 'facility_asset_index', 'facility_dashboard_index'])) {
            return $err;
        }

        $validator = Validator::make($request->all(), [
            'qr_payload' => 'required_without:qr_token|string|max:255',
            'qr_token'   => 'required_without:qr_payload|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Validation error', 'errors' => $validator->errors()], 422);
        }

        $societyId = $this->resolveUserSociety($request);
        $raw = $request->input('qr_payload') ?: $request->input('qr_token');

        $asset = $this->facilityService->findAssetByQr($raw, auth()->user()->role === 'super_admin' ? null : $societyId);

        if (!$asset) {
            return response()->json([
                'success' => false,
                'status'  => false,
                'message' => 'Asset QR code not recognized for your society.',
            ], 404);
        }

        $checklists = $this->facilityService->getChecklistsForAsset($asset);
        $openWorkOrders = $asset->workOrders()->whereNotIn('status', ['completed', 'cancelled'])->take(5)->get();
        $recentLogs = $asset->checklistLogs()->with('inspector:id,name')->take(5)->get();
        $upcomingPm = $asset->preventiveMaintenances()->orderBy('next_due_date')->take(3)->get();

        return response()->json([
            'success' => true,
            'status'  => true,
            'message' => 'Asset scanned successfully.',
            'data'    => [
                'asset'            => $asset,
                'qr_payload'       => $asset->qr_payload,
                'checklists'       => $checklists,
                'open_work_orders' => $openWorkOrders,
                'recent_logs'      => $recentLogs,
                'upcoming_pms'     => $upcomingPm,
            ],
        ]);
    }

    /**
     * GET /api/v1/facility/assets/{id}
     */
    public function showAsset(Request $request, int $id): JsonResponse
    {
        $asset = FacilityAsset::with(['society:id,name', 'building:id,name,code', 'location:id,name,floor_number'])->find($id);
        if (!$asset) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Asset not found.'], 404);
        }

        if ($err = $this->ensureSameSociety($asset->society_id, $this->resolveUserSociety($request))) {
            return $err;
        }

        return response()->json([
            'success' => true,
            'status'  => true,
            'data'    => [
                'asset'      => $asset,
                'checklists' => $this->facilityService->getChecklistsForAsset($asset),
                'recent_logs' => $asset->checklistLogs()->with('inspector:id,name')->take(10)->get(),
                'work_orders' => $asset->workOrders()->with('assignee:id,name')->take(10)->get(),
            ],
        ]);
    }

    /**
     * GET /api/v1/facility/checklists/{assetId}
     */
    public function checklistsForAsset(Request $request, int $assetId): JsonResponse
    {
        $asset = FacilityAsset::find($assetId);
        if (!$asset) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Asset not found.'], 404);
        }

        if ($err = $this->ensureSameSociety($asset->society_id, $this->resolveUserSociety($request))) {
            return $err;
        }

        return response()->json([
            'success' => true,
            'status'  => true,
            'data'    => $this->facilityService->getChecklistsForAsset($asset),
        ]);
    }

    /**
     * POST /api/v1/facility/checklists/submit
     */
    public function submitChecklist(Request $request): JsonResponse
    {
        if ($err = $this->ensureRoleOrPermission(['employee', 'labor'], ['facility_checklist_submit', 'facility_checklist_create'], 'Only maintenance staff or authorized facility admins can submit checklists.')) {
            return $err;
        }

        $validator = Validator::make($request->all(), [
            'asset_id'         => 'required|exists:facility_assets,id',
            'checklist_id'     => 'required|exists:asset_checklists,id',
            'responses'        => 'required',
            'overall_status'   => 'nullable|in:ok,attention_needed,critical',
            'qr_scanned'       => 'nullable|boolean',
            'latitude'         => 'nullable|numeric',
            'longitude'        => 'nullable|numeric',
            'notes'            => 'nullable|string|max:1000',
            'raise_work_order' => 'nullable|boolean',
            'photo'            => 'nullable|image|max:5120',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Validation error', 'errors' => $validator->errors()], 422);
        }

        $asset = FacilityAsset::findOrFail($request->input('asset_id'));
        $checklist = AssetChecklist::findOrFail($request->input('checklist_id'));

        if ($err = $this->ensureSameSociety($asset->society_id, $this->resolveUserSociety($request))) {
            return $err;
        }

        try {
            $result = $this->facilityService->submitChecklist(
                $asset,
                $checklist,
                auth()->user(),
                $request->only(['responses', 'overall_status', 'qr_scanned', 'latitude', 'longitude', 'notes', 'raise_work_order']),
                $request->file('photo')
            );

            return response()->json([
                'success' => true,
                'status'  => true,
                'message' => $result['work_order']
                    ? "Checklist submitted and Work Order #{$result['work_order']->wo_number} auto-created."
                    : 'Checklist submitted successfully.',
                'data'    => $result,
            ], 201);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * GET /api/v1/facility/checklists/logs
     */
    public function checklistLogs(Request $request): JsonResponse
    {
        if ($err = $this->ensureRoleOrPermission(['employee', 'labor', 'guard'], ['facility_checklist_logs', 'facility_checklist_submit', 'facility_checklist_index', 'facility_dashboard_index'])) {
            return $err;
        }

        $societyId = $this->resolveUserSociety($request);
        if (!$societyId) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Society not assigned.'], 400);
        }

        $logs = AssetChecklistLog::with(['asset:id,name,asset_code', 'checklist:id,title,frequency', 'inspector:id,name'])
            ->where('society_id', $societyId)
            ->when($request->filled('asset_id'), fn($q) => $q->where('asset_id', $request->asset_id))
            ->when($request->filled('overall_status'), fn($q) => $q->where('overall_status', $request->overall_status))
            ->latest('inspected_at')
            ->paginate(20);

        return response()->json([
            'success'    => true,
            'status'     => true,
            'data'       => $logs->items(),
            'pagination' => [
                'current_page' => $logs->currentPage(),
                'last_page'    => $logs->lastPage(),
                'total'        => $logs->total(),
            ],
        ]);
    }

    /**
     * GET /api/v1/facility/preventive-maintenance
     */
    public function preventiveMaintenances(Request $request): JsonResponse
    {
        if ($err = $this->ensureRoleOrPermission(['employee', 'labor', 'guard'], ['preventive_maintenance_index', 'preventive_maintenance_show', 'facility_dashboard_index'])) {
            return $err;
        }

        $societyId = $this->resolveUserSociety($request);
        if (!$societyId) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Society not assigned.'], 400);
        }

        $this->facilityService->syncPreventiveMaintenanceStatuses($societyId);

        $items = PreventiveMaintenance::with(['asset:id,name,asset_code,building_id', 'assignee:id,name'])
            ->where('society_id', $societyId)
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->orderBy('next_due_date')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'status'  => true,
            'data'    => $items->items(),
            'pagination' => [
                'current_page' => $items->currentPage(),
                'last_page'    => $items->lastPage(),
                'total'        => $items->total(),
            ],
        ]);
    }

    /**
     * POST /api/v1/facility/preventive-maintenance/{id}/complete
     */
    public function completePreventiveMaintenance(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensureRoleOrPermission(['employee', 'labor'], ['preventive_maintenance_complete', 'preventive_maintenance_edit'], 'Only maintenance staff or authorized facility admins can complete PM tasks.')) {
            return $err;
        }

        $pm = PreventiveMaintenance::with('asset')->find($id);
        if (!$pm) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Schedule not found.'], 404);
        }

        if ($err = $this->ensureSameSociety($pm->society_id, $this->resolveUserSociety($request))) {
            return $err;
        }

        $updated = $this->facilityService->completePreventiveMaintenance($pm, auth()->user(), $request->only([
            'service_date', 'actual_cost', 'notes', 'log_work_order',
        ]));

        return response()->json([
            'success' => true,
            'status'  => true,
            'message' => 'Preventive maintenance completed.',
            'data'    => $updated,
        ]);
    }

    /**
     * GET /api/v1/facility/work-orders
     */
    public function workOrders(Request $request): JsonResponse
    {
        if ($err = $this->ensureRoleOrPermission(['employee', 'labor', 'guard'], ['work_order_index', 'work_order_show', 'work_order_execute', 'facility_dashboard_index'])) {
            return $err;
        }

        $user = auth()->user();
        $societyId = $this->resolveUserSociety($request);
        if (!$societyId) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Society not assigned.'], 400);
        }

        $scope = $request->input('scope', 'society');
        $query = WorkOrder::with(['asset:id,name,asset_code', 'building:id,name', 'location:id,name', 'assignee:id,name'])
            ->where('society_id', $societyId)
            ->when($scope === 'my', fn($q) => $q->where('assigned_to', $user->id))
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->when($request->filled('priority'), fn($q) => $q->where('priority', $request->priority))
            ->latest();

        $wos = $query->paginate(20);

        return response()->json([
            'success'    => true,
            'status'     => true,
            'data'       => $wos->items(),
            'pagination' => [
                'current_page' => $wos->currentPage(),
                'last_page'    => $wos->lastPage(),
                'total'        => $wos->total(),
            ],
        ]);
    }

    /**
     * POST /api/v1/facility/work-orders
     */
    public function storeWorkOrder(Request $request): JsonResponse
    {
        if ($err = $this->ensureRoleOrPermission(['employee', 'labor'], ['work_order_create', 'work_order_execute'], 'Residents should submit complaints via /api/v1/tickets.')) {
            return $err;
        }

        $validator = Validator::make($request->all(), [
            'asset_id'     => 'nullable|exists:facility_assets,id',
            'building_id'  => 'nullable|exists:facility_buildings,id',
            'location_id'  => 'nullable|exists:facility_locations,id',
            'assigned_to'  => 'nullable|exists:users,id',
            'vendor_name'  => 'nullable|string|max:150',
            'vendor_phone' => 'nullable|string|max:40',
            'title'        => 'required|string|max:255',
            'description'  => 'nullable|string|max:2000',
            'priority'     => 'nullable|in:low,medium,high,urgent',
            'work_type'    => 'nullable|in:breakdown,preventive,inspection,installation,other',
            'before_photo' => 'nullable|image|max:5120',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Validation error', 'errors' => $validator->errors()], 422);
        }

        $societyId = $this->resolveUserSociety($request);
        if (!$societyId) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Society not assigned.'], 400);
        }

        try {
            $wo = $this->facilityService->createWorkOrder(
                auth()->user(),
                array_merge($validator->validated(), ['society_id' => $societyId]),
                $request->file('before_photo')
            );

            return response()->json([
                'success' => true,
                'status'  => true,
                'message' => "Work Order #{$wo->wo_number} created successfully.",
                'data'    => $wo,
            ], 201);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * GET /api/v1/facility/work-orders/{id}
     */
    public function showWorkOrder(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensureRoleOrPermission(['employee', 'labor', 'guard'], ['work_order_index', 'work_order_show', 'work_order_execute', 'facility_dashboard_index'])) {
            return $err;
        }

        $wo = WorkOrder::with(['asset', 'building', 'location', 'assignee:id,name,phone', 'creator:id,name', 'verifier:id,name', 'logs.user:id,name'])->find($id);
        if (!$wo) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Work order not found.'], 404);
        }

        if ($err = $this->ensureSameSociety($wo->society_id, $this->resolveUserSociety($request))) {
            return $err;
        }

        return response()->json(['success' => true, 'status' => true, 'data' => $wo]);
    }

    /**
     * POST /api/v1/facility/work-orders/{id}/assign
     */
    public function assignWorkOrder(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensureRoleOrPermission([], ['work_order_assign', 'work_order_edit'], 'Only authorized facility managers can assign work orders.')) {
            return $err;
        }

        $wo = WorkOrder::find($id);
        if (!$wo) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Work order not found.'], 404);
        }

        if ($err = $this->ensureSameSociety($wo->society_id, $this->resolveUserSociety($request))) {
            return $err;
        }

        try {
            $updated = $this->facilityService->assignWorkOrder(
                $wo,
                auth()->user(),
                $request->input('assigned_to'),
                $request->input('vendor_name'),
                $request->input('vendor_phone'),
                $request->input('notes')
            );

            return response()->json(['success' => true, 'status' => true, 'message' => 'Work order assigned.', 'data' => $updated]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * POST /api/v1/facility/work-orders/{id}/start
     */
    public function startWorkOrder(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensureRoleOrPermission(['employee', 'labor'], ['work_order_execute', 'work_order_edit'], 'Only assigned staff or facility managers can start work orders.')) {
            return $err;
        }

        $wo = WorkOrder::find($id);
        if (!$wo) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Work order not found.'], 404);
        }

        if ($err = $this->ensureSameSociety($wo->society_id, $this->resolveUserSociety($request))) {
            return $err;
        }

        try {
            $updated = $this->facilityService->startWorkOrder($wo, auth()->user(), $request->file('before_photo'), $request->input('notes'));
            return response()->json(['success' => true, 'status' => true, 'message' => 'Work started.', 'data' => $updated]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * POST /api/v1/facility/work-orders/{id}/complete
     */
    public function completeWorkOrder(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensureRoleOrPermission(['employee', 'labor'], ['work_order_execute', 'work_order_edit'], 'Only assigned staff or facility managers can complete work orders.')) {
            return $err;
        }

        $wo = WorkOrder::find($id);
        if (!$wo) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Work order not found.'], 404);
        }

        if ($err = $this->ensureSameSociety($wo->society_id, $this->resolveUserSociety($request))) {
            return $err;
        }

        try {
            $updated = $this->facilityService->completeWorkOrder(
                $wo,
                auth()->user(),
                $request->only(['spare_parts_used', 'labor_cost', 'parts_cost', 'resolution_notes', 'auto_verify']),
                $request->file('after_photo')
            );

            return response()->json(['success' => true, 'status' => true, 'message' => 'Work order marked completed.', 'data' => $updated]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * POST /api/v1/facility/work-orders/{id}/verify
     */
    public function verifyWorkOrder(Request $request, int $id): JsonResponse
    {
        if ($err = $this->ensureRoleOrPermission([], ['work_order_verify', 'work_order_edit'], 'Only authorized facility managers can verify and close work orders.')) {
            return $err;
        }

        $wo = WorkOrder::find($id);
        if (!$wo) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Work order not found.'], 404);
        }

        if ($err = $this->ensureSameSociety($wo->society_id, $this->resolveUserSociety($request))) {
            return $err;
        }

        try {
            $updated = $this->facilityService->verifyWorkOrder($wo, auth()->user(), $request->input('resolution_notes'));
            return response()->json(['success' => true, 'status' => true, 'message' => 'Work order verified & closed.', 'data' => $updated]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'status' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * GET /api/v1/facility/guard/vendor-work-orders
     * Allows gate guards to verify incoming AMC / maintenance vendors against active work orders or due PMs.
     */
    public function guardVendorVerification(Request $request): JsonResponse
    {
        if ($err = $this->ensureRoleOrPermission(['guard'], ['work_order_assign', 'work_order_index', 'guard_index'], 'Only security guards or facility managers can verify vendor entries.')) {
            return $err;
        }

        $societyId = $this->resolveUserSociety($request);
        if (!$societyId) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Society not assigned.'], 400);
        }

        $activeVendorWos = WorkOrder::with(['asset:id,name,asset_code', 'building:id,name'])
            ->where('society_id', $societyId)
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->whereNotNull('vendor_name')
            ->when($request->filled('wo_number'), fn($q) => $q->where('wo_number', $request->wo_number))
            ->latest()
            ->get(['id', 'wo_number', 'title', 'asset_id', 'building_id', 'vendor_name', 'vendor_phone', 'status', 'priority']);

        $dueVendorPms = PreventiveMaintenance::with(['asset:id,name,asset_code'])
            ->where('society_id', $societyId)
            ->whereIn('status', ['due_soon', 'overdue'])
            ->whereNotNull('vendor_name')
            ->orderBy('next_due_date')
            ->get(['id', 'asset_id', 'title', 'vendor_name', 'vendor_phone', 'next_due_date', 'status']);

        return response()->json([
            'success' => true,
            'status'  => true,
            'data'    => [
                'active_vendor_work_orders' => $activeVendorWos,
                'due_vendor_pms'            => $dueVendorPms,
            ],
        ]);
    }
}
