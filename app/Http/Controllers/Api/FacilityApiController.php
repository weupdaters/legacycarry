<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AssetChecklist;
use App\Models\AssetChecklistLog;
use App\Models\FacilityAsset;
use App\Models\FacilityBuilding;
use App\Models\PreventiveMaintenance;
use App\Models\WorkOrder;
use App\Services\FacilityService;
use App\Services\IdempotencyService;
use App\Services\QrCodeService;
use App\Services\SecureUploadService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

class FacilityApiController extends Controller
{
    public function __construct(
        protected FacilityService $facilityService,
        protected IdempotencyService $idempotencyService,
        protected QrCodeService $qrService
    ) {
    }

    protected function resolveUserSociety(Request $request): ?int
    {
        $user = auth()->user();
        if ($user->role === 'super_admin' && $request->filled('society_id')) {
            return (int) $request->input('society_id');
        }

        return FacilityService::resolveSocietyId($user, $request->filled('society_id') ? (int) $request->input('society_id') : null)
            ?: (function_exists('getSocietyId') ? getSocietyId() : null);
    }

    protected function hasPrivilegedFacilityAccess(array $permissions = []): bool
    {
        $user = auth()->user();
        if (!$user) {
            return false;
        }
        if ($user->role === 'super_admin') {
            return true;
        }
        if (function_exists('has_permission')) {
            foreach ($permissions as $perm) {
                if (has_permission($perm)) {
                    return true;
                }
            }
        }
        return false;
    }

    protected function canViewFullAssetDetails(): bool
    {
        $user = auth()->user();
        if (!$user || $user->role === 'guard') {
            return false;
        }
        if (in_array($user->role, ['super_admin', 'employee', 'labor'], true)) {
            return true;
        }
        return $this->hasPrivilegedFacilityAccess([
            'facility_asset_show',
            'facility_asset_index',
            'facility_asset_edit',
            'facility_checklist_submit',
            'facility_dashboard_index',
            'work_order_index',
            'resident_index',
        ]);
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

        $isFullAccess = $this->canViewFullAssetDetails();

        $assets = FacilityAsset::with(['building:id,name,code', 'location:id,name,floor_number'])
            ->where('society_id', $societyId)
            ->when($request->filled('building_id'), fn($q) => $q->where('building_id', $request->building_id))
            ->when($request->filled('category'), fn($q) => $q->where('category', $request->category))
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->when($request->filled('search'), function ($q) use ($request) {
                $s = addcslashes(trim((string) $request->search), '%_\\');
                $q->where(function ($sq) use ($s) {
                    $sq->where('name', 'LIKE', "%{$s}%")
                       ->orWhere('asset_code', 'LIKE', "%{$s}%");
                });
            })
            ->orderBy('name')
            ->paginate(20);

        $items = $isFullAccess
            ? $assets->items()
            : collect($assets->items())->map(fn (FacilityAsset $a) => [
                'id'          => $a->id,
                'name'        => $a->name,
                'asset_code'  => $a->asset_code,
                'category'    => $a->category,
                'building_id' => $a->building_id,
                'location_id' => $a->location_id,
                'status'      => $a->status,
                'building'    => $a->building ? [
                    'id'   => $a->building->id,
                    'name' => $a->building->name,
                    'code' => $a->building->code,
                ] : null,
                'location'    => $a->location ? [
                    'id'           => $a->location->id,
                    'name'         => $a->location->name,
                    'floor_number' => $a->location->floor_number,
                ] : null,
            ])->values()->all();

        return response()->json([
            'success'    => true,
            'status'     => true,
            'message'    => 'Assets fetched successfully.',
            'data'       => $items,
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
        $raw = (string) ($request->input('qr_payload') ?: $request->input('qr_token'));
        $extracted = $this->qrService->extractToken($raw);

        if (!$this->qrService->isValidTokenOrCode($extracted)) {
            return response()->json([
                'success' => false,
                'status'  => false,
                'message' => 'Invalid QR code payload format.',
            ], 422);
        }

        $asset = $this->facilityService->findAssetByQr($raw, auth()->user()->role === 'super_admin' ? null : $societyId);

        if (!$asset) {
            return response()->json([
                'success' => false,
                'status'  => false,
                'message' => 'Asset QR code not recognized for your society.',
            ], 404);
        }

        $user = auth()->user();
        // Guards ALWAYS receive the restricted gate-verification payload regardless of any extra permissions
        $isRestrictedGuard = $user->role === 'guard';

        if ($isRestrictedGuard) {
            $activeVendorWos = $asset->workOrders()
                ->whereNotIn('status', ['completed', 'cancelled'])
                ->whereNotNull('vendor_name')
                ->take(5)
                ->get(['id', 'wo_number', 'title', 'status', 'priority', 'vendor_name']);

            $dueVendorPms = $asset->preventiveMaintenances()
                ->whereIn('status', ['due_soon', 'overdue'])
                ->whereNotNull('vendor_name')
                ->orderBy('next_due_date')
                ->take(3)
                ->get(['id', 'title', 'vendor_name', 'next_due_date', 'status']);

            return response()->json([
                'success' => true,
                'status'  => true,
                'message' => 'Asset verified for gate security.',
                'data'    => [
                    'restricted_guard_view' => true,
                    'asset'                 => [
                        'id'              => $asset->id,
                        'asset_code'      => $asset->asset_code,
                        'name'            => $asset->name,
                        'category'        => $asset->category,
                        'status'          => $asset->status,
                        'building'        => $asset->building ? ['id' => $asset->building->id, 'name' => $asset->building->name, 'code' => $asset->building->code] : null,
                        'location'        => $asset->location ? ['id' => $asset->location->id, 'name' => $asset->location->name, 'floor_number' => $asset->location->floor_number] : null,
                        'amc_vendor_name' => $asset->amc_vendor_name,
                        'amc_end_date'    => optional($asset->amc_end_date)->format('Y-m-d'),
                    ],
                    'checklists'            => [],
                    'open_work_orders'      => $activeVendorWos,
                    'recent_logs'           => [],
                    'upcoming_pms'          => $dueVendorPms,
                ],
            ]);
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
                'restricted_guard_view' => false,
                'asset'                 => $asset,
                'qr_payload'            => $asset->qr_payload,
                'checklists'            => $checklists,
                'open_work_orders'      => $openWorkOrders,
                'recent_logs'           => $recentLogs,
                'upcoming_pms'          => $upcomingPm,
            ],
        ]);
    }

    /**
     * GET /api/v1/facility/assets/{id}
     */
    public function showAsset(Request $request, int $id): JsonResponse
    {
        if (!$this->canViewFullAssetDetails()) {
            return response()->json([
                'success' => false,
                'status'  => false,
                'message' => 'Unauthorized to view detailed asset records.',
            ], 403);
        }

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
        if ($err = $this->ensureRoleOrPermission(['employee', 'labor'], ['facility_checklist_submit', 'facility_checklist_index', 'facility_checklist_show', 'facility_dashboard_index'], 'Unauthorized to view asset checklist templates.')) {
            return $err;
        }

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
            'latitude'         => 'nullable|numeric|between:-90,90',
            'longitude'        => 'nullable|numeric|between:-180,180',
            'notes'            => 'nullable|string|max:1000',
            'raise_work_order' => 'nullable|boolean',
            'photo'            => 'nullable|file|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Validation error', 'errors' => $validator->errors()], 422);
        }

        if ($errMsg = SecureUploadService::validateImageFile($request->file('photo'))) {
            return response()->json(['success' => false, 'status' => false, 'message' => $errMsg, 'errors' => ['photo' => [$errMsg]]], 422);
        }

        $asset = FacilityAsset::findOrFail($request->input('asset_id'));
        $checklist = AssetChecklist::findOrFail($request->input('checklist_id'));

        $userSocietyId = $this->resolveUserSociety($request);
        if ($err = $this->ensureSameSociety($asset->society_id, $userSocietyId)) {
            return $err;
        }
        if ($err = $this->ensureSameSociety($checklist->society_id, $userSocietyId)) {
            return $err;
        }

        return $this->idempotencyService->execute($request, 'facility.checklists.submit', function () use ($request, $asset, $checklist) {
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
        });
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

        $validator = Validator::make($request->all(), [
            'service_date'   => 'nullable|date_format:Y-m-d',
            'actual_cost'    => 'nullable|numeric|min:0|max:' . FacilityService::MAX_COST,
            'notes'          => 'nullable|string|max:1000',
            'log_work_order' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Validation error', 'errors' => $validator->errors()], 422);
        }

        return $this->idempotencyService->execute($request, "facility.pm.{$id}.complete", function () use ($pm, $validator) {
            try {
                $updated = $this->facilityService->completePreventiveMaintenance($pm, auth()->user(), $validator->validated());

                return response()->json([
                    'success' => true,
                    'status'  => true,
                    'message' => 'Preventive maintenance completed.',
                    'data'    => $updated,
                ]);
            } catch (InvalidArgumentException $e) {
                return response()->json(['success' => false, 'status' => false, 'message' => $e->getMessage()], 422);
            }
        });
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

        $canViewSocietyWide = $user->role === 'super_admin'
            || $user->role === 'guard'
            || $this->hasPrivilegedFacilityAccess([
                'work_order_index',
                'work_order_show',
                'work_order_edit',
                'work_order_verify',
                'facility_dashboard_index',
                'resident_index',
            ]);

        $requestedScope = $request->input('scope');
        if ($requestedScope === 'society' && !$canViewSocietyWide) {
            return response()->json([
                'success' => false,
                'status'  => false,
                'message' => 'Unauthorized to list all society work orders.',
            ], 403);
        }

        $scope = $requestedScope ?: ($canViewSocietyWide ? 'society' : 'my');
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
            'asset_id'                   => 'nullable|exists:facility_assets,id',
            'building_id'                => 'nullable|exists:facility_buildings,id',
            'location_id'                => 'nullable|exists:facility_locations,id',
            'ticket_id'                  => 'nullable|exists:tickets,id',
            'checklist_log_id'           => 'nullable|exists:asset_checklist_logs,id',
            'preventive_maintenance_id'  => 'nullable|exists:preventive_maintenances,id',
            'assigned_to'                => 'nullable|exists:users,id',
            'vendor_name'  => 'nullable|string|max:150',
            'vendor_phone' => 'nullable|string|max:40',
            'title'        => 'required|string|max:255',
            'description'  => 'nullable|string|max:2000',
            'priority'     => 'nullable|in:low,medium,high,urgent',
            'work_type'    => 'nullable|in:breakdown,preventive,inspection,installation,other',
            'before_photo' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Validation error', 'errors' => $validator->errors()], 422);
        }

        if ($errMsg = SecureUploadService::validateImageFile($request->file('before_photo'))) {
            return response()->json(['success' => false, 'status' => false, 'message' => $errMsg, 'errors' => ['before_photo' => [$errMsg]]], 422);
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
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'status' => false, 'message' => $e->getMessage()], 403);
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

        $user = auth()->user();
        $canViewAny = in_array($user->role, ['super_admin', 'guard'], true)
            || $this->hasPrivilegedFacilityAccess(['work_order_index', 'work_order_show', 'work_order_edit', 'work_order_verify', 'facility_dashboard_index', 'resident_index']);
        if (!$canViewAny && (int) $wo->assigned_to !== (int) $user->id && (int) $wo->created_by !== (int) $user->id) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Unauthorized to view this work order.'], 403);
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

        $validator = Validator::make($request->all(), [
            'assigned_to'  => 'nullable|exists:users,id',
            'vendor_name'  => 'nullable|string|max:150',
            'vendor_phone' => 'nullable|string|max:40',
            'notes'        => 'nullable|string|max:500',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Validation error', 'errors' => $validator->errors()], 422);
        }

        $validated = $validator->validated();

        try {
            $updated = $this->facilityService->assignWorkOrder(
                $wo,
                auth()->user(),
                isset($validated['assigned_to']) ? (int) $validated['assigned_to'] : null,
                $validated['vendor_name'] ?? null,
                $validated['vendor_phone'] ?? null,
                $validated['notes'] ?? null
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

        $validator = Validator::make($request->all(), [
            'before_photo' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:5120',
            'notes'        => 'nullable|string|max:1000',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Validation error', 'errors' => $validator->errors()], 422);
        }
        if ($errMsg = SecureUploadService::validateImageFile($request->file('before_photo'))) {
            return response()->json(['success' => false, 'status' => false, 'message' => $errMsg, 'errors' => ['before_photo' => [$errMsg]]], 422);
        }

        try {
            $updated = $this->facilityService->startWorkOrder($wo, auth()->user(), $request->file('before_photo'), $request->input('notes'));
            return response()->json(['success' => true, 'status' => true, 'message' => 'Work started.', 'data' => $updated]);
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'status' => false, 'message' => $e->getMessage()], 403);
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

        $validator = Validator::make($request->all(), [
            'spare_parts_used' => 'nullable',
            'labor_cost'       => 'nullable|numeric|min:0|max:' . FacilityService::MAX_COST,
            'parts_cost'       => 'nullable|numeric|min:0|max:' . FacilityService::MAX_COST,
            'resolution_notes' => 'nullable|string|max:2000',
            'auto_verify'      => 'nullable|boolean',
            'after_photo'      => 'nullable|file|mimes:jpg,jpeg,png,webp|max:5120',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Validation error', 'errors' => $validator->errors()], 422);
        }
        if ($errMsg = SecureUploadService::validateImageFile($request->file('after_photo'))) {
            return response()->json(['success' => false, 'status' => false, 'message' => $errMsg, 'errors' => ['after_photo' => [$errMsg]]], 422);
        }

        return $this->idempotencyService->execute($request, "facility.work_orders.{$id}.complete", function () use ($request, $wo) {
            try {
                // Never trust client-supplied total_cost; server strictly recalculates inside lockForUpdate transaction
                $updated = $this->facilityService->completeWorkOrder(
                    $wo,
                    auth()->user(),
                    $request->only(['spare_parts_used', 'labor_cost', 'parts_cost', 'resolution_notes', 'auto_verify']),
                    $request->file('after_photo')
                );

                return response()->json(['success' => true, 'status' => true, 'message' => 'Work order marked completed.', 'data' => $updated]);
            } catch (AuthorizationException $e) {
                return response()->json(['success' => false, 'status' => false, 'message' => $e->getMessage()], 403);
            } catch (InvalidArgumentException $e) {
                return response()->json(['success' => false, 'status' => false, 'message' => $e->getMessage()], 422);
            }
        });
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

        $validator = Validator::make($request->all(), [
            'resolution_notes' => 'nullable|string|max:2000',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'status' => false, 'message' => 'Validation error', 'errors' => $validator->errors()], 422);
        }

        return $this->idempotencyService->execute($request, "facility.work_orders.{$id}.verify", function () use ($request, $wo) {
            try {
                $updated = $this->facilityService->verifyWorkOrder($wo, auth()->user(), $request->input('resolution_notes'));
                return response()->json(['success' => true, 'status' => true, 'message' => 'Work order verified & closed.', 'data' => $updated]);
            } catch (InvalidArgumentException $e) {
                return response()->json(['success' => false, 'status' => false, 'message' => $e->getMessage()], 422);
            }
        });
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

        $user = auth()->user();
        $isGuardRole = $user->role === 'guard';

        $woCols = $isGuardRole
            ? ['id', 'wo_number', 'title', 'asset_id', 'building_id', 'vendor_name', 'status', 'priority']
            : ['id', 'wo_number', 'title', 'asset_id', 'building_id', 'vendor_name', 'vendor_phone', 'status', 'priority'];

        $pmCols = $isGuardRole
            ? ['id', 'asset_id', 'title', 'vendor_name', 'next_due_date', 'status']
            : ['id', 'asset_id', 'title', 'vendor_name', 'vendor_phone', 'next_due_date', 'status'];

        $activeVendorWos = WorkOrder::with(['asset:id,name,asset_code', 'building:id,name'])
            ->where('society_id', $societyId)
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->whereNotNull('vendor_name')
            ->when($request->filled('wo_number'), fn($q) => $q->where('wo_number', $request->wo_number))
            ->latest()
            ->get($woCols);

        $dueVendorPms = PreventiveMaintenance::with(['asset:id,name,asset_code'])
            ->where('society_id', $societyId)
            ->whereIn('status', ['due_soon', 'overdue'])
            ->whereNotNull('vendor_name')
            ->orderBy('next_due_date')
            ->get($pmCols);

        return response()->json([
            'success' => true,
            'status'  => true,
            'data'    => [
                'restricted_guard_view'     => $isGuardRole,
                'active_vendor_work_orders' => $activeVendorWos,
                'due_vendor_pms'            => $dueVendorPms,
            ],
        ]);
    }
}
