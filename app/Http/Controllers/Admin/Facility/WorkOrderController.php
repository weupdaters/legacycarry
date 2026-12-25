<?php

namespace App\Http\Controllers\Admin\Facility;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Facility\FacilityContextTrait;
use App\Models\FacilityAsset;
use App\Models\FacilityBuilding;
use App\Models\Ticket;
use App\Models\WorkOrder;
use App\Services\FacilityService;
use App\Services\SecureUploadService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use InvalidArgumentException;

class WorkOrderController extends Controller
{
    use FacilityContextTrait;

    public function __construct(protected FacilityService $facilityService)
    {
    }

    public function index(Request $request)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['work_order_index', 'work_order_show']);
        $societyId = $ctx['societyId'];

        $workOrders = WorkOrder::with(['society', 'asset', 'building', 'location', 'assignee', 'ticket'])
            ->when($societyId, fn($q) => $q->where('society_id', $societyId))
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->when($request->filled('priority'), fn($q) => $q->where('priority', $request->priority))
            ->when($request->filled('work_type'), fn($q) => $q->where('work_type', $request->work_type))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $assets = FacilityAsset::when($societyId, fn($q) => $q->where('society_id', $societyId))
            ->orderBy('name')
            ->get(['id', 'society_id', 'building_id', 'location_id', 'name', 'asset_code']);

        $buildings = FacilityBuilding::when($societyId, fn($q) => $q->where('society_id', $societyId))
            ->orderBy('name')
            ->get(['id', 'society_id', 'name']);

        $staffUsers = $this->staffUsersForSociety($societyId);

        return view('facility.work-orders.index', array_merge($ctx, [
            'workOrders' => $workOrders,
            'assets'     => $assets,
            'buildings'  => $buildings,
            'staffUsers' => $staffUsers,
            'workTypes'  => WorkOrder::WORK_TYPES,
        ]));
    }

    public function store(Request $request)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'work_order_create');

        $validated = $request->validate([
            'society_id'   => $ctx['isSuperAdmin'] ? 'required|exists:societies,id' : 'nullable',
            'asset_id'     => 'nullable|exists:facility_assets,id',
            'building_id'  => 'nullable|exists:facility_buildings,id',
            'location_id'  => 'nullable|exists:facility_locations,id',
            'assigned_to'  => 'nullable|exists:users,id',
            'vendor_name'  => 'nullable|string|max:150',
            'vendor_phone' => 'nullable|string|max:40',
            'title'        => 'required|string|max:255',
            'description'  => 'nullable|string|max:2000',
            'priority'      => 'required|in:low,medium,high,urgent',
            'work_type'     => 'required|in:' . implode(',', array_keys(WorkOrder::WORK_TYPES)),
            'is_payable'    => 'nullable|boolean',
            'payout_amount' => 'nullable|numeric|min:0|max:' . FacilityService::MAX_COST,
            'before_photo'  => 'nullable|file|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        if ($errMsg = SecureUploadService::validateImageFile($request->file('before_photo'))) {
            return back()->withInput()->withErrors(['before_photo' => $errMsg]);
        }

        $societyId = $ctx['isSuperAdmin'] ? (int) $validated['society_id'] : (int) $ctx['societyId'];

        try {
            $wo = $this->facilityService->createWorkOrder($ctx['user'], array_merge($validated, [
                'society_id' => $societyId,
            ]), $request->file('before_photo'));

            return redirect()->route($this->routePrefix . '.work-orders.show', $wo->id)
                ->with('success', "Work Order #{$wo->wo_number} created.");
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function show(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['work_order_show', 'work_order_index']);
        $wo = WorkOrder::with([
            'society',
            'asset',
            'building',
            'location',
            'ticket',
            'checklistLog',
            'preventiveMaintenance',
            'creator',
            'assignee',
            'verifier',
            'logs.user',
        ])->findOrFail($id);

        $this->authorizeSocietyRecord($wo->society_id, $ctx);
        $staffUsers = $this->staffUsersForSociety($wo->society_id);
        $assets = FacilityAsset::where('society_id', $wo->society_id)->orderBy('name')->get(['id', 'name', 'asset_code']);
        $buildings = FacilityBuilding::where('society_id', $wo->society_id)->orderBy('name')->get(['id', 'name']);
        $workTypes = WorkOrder::WORK_TYPES;

        return view('facility.work-orders.show', array_merge($ctx, compact('wo', 'staffUsers', 'assets', 'buildings', 'workTypes')));
    }

    public function update(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'work_order_edit');
        $wo = WorkOrder::findOrFail($id);
        $this->authorizeSocietyRecord($wo->society_id, $ctx);

        $validated = $request->validate([
            'title'       => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'priority'    => 'required|in:low,medium,high,urgent',
            'work_type'   => 'required|in:' . implode(',', array_keys(WorkOrder::WORK_TYPES)),
            'asset_id'    => 'nullable|exists:facility_assets,id',
            'building_id' => 'nullable|exists:facility_buildings,id',
        ]);

        try {
            $hierarchy = FacilityService::validateHierarchy(
                (int) $wo->society_id,
                !empty($validated['building_id']) ? (int) $validated['building_id'] : null,
                null,
                !empty($validated['asset_id']) ? (int) $validated['asset_id'] : null
            );
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $validated['building_id'] = $hierarchy['building_id'];
        $validated['asset_id'] = $hierarchy['asset_id'];

        $wo->update($validated);

        $this->facilityService->recordWorkOrderLog(
            $wo,
            $ctx['user'],
            'updated',
            $wo->status,
            $wo->status,
            'Work order details updated.'
        );

        return back()->with('success', 'Work order updated.');
    }

    public function assign(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['work_order_assign', 'work_order_edit']);
        $wo = WorkOrder::findOrFail($id);
        $this->authorizeSocietyRecord($wo->society_id, $ctx);

        $validated = $request->validate([
            'assigned_to'  => 'nullable|exists:users,id',
            'vendor_name'  => 'nullable|string|max:150',
            'vendor_phone' => 'nullable|string|max:40',
            'notes'        => 'nullable|string|max:500',
        ]);

        try {
            $this->facilityService->assignWorkOrder(
                $wo,
                $ctx['user'],
                $validated['assigned_to'] ?? null,
                $validated['vendor_name'] ?? null,
                $validated['vendor_phone'] ?? null,
                $validated['notes'] ?? null
            );

            return back()->with('success', 'Work order assignment updated.');
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function start(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['work_order_execute', 'work_order_edit']);
        $wo = WorkOrder::findOrFail($id);
        $this->authorizeSocietyRecord($wo->society_id, $ctx);

        $request->validate([
            'before_photo' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:5120',
            'notes'        => 'nullable|string|max:1000',
        ]);
        if ($errMsg = SecureUploadService::validateImageFile($request->file('before_photo'))) {
            return back()->withErrors(['before_photo' => $errMsg]);
        }

        try {
            $this->facilityService->startWorkOrder($wo, $ctx['user'], $request->file('before_photo'), $request->input('notes'));
            return back()->with('success', 'Work order marked In Progress.');
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function complete(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['work_order_execute', 'work_order_edit']);
        $wo = WorkOrder::findOrFail($id);
        $this->authorizeSocietyRecord($wo->society_id, $ctx);

        $validated = $request->validate([
            'labor_cost'                 => 'nullable|numeric|min:0|max:' . FacilityService::MAX_COST,
            'parts_cost'                 => 'nullable|numeric|min:0|max:' . FacilityService::MAX_COST,
            'spare_parts_used'           => 'nullable|array',
            'spare_parts_used.*.name'    => 'nullable|string|max:150',
            'spare_parts_used.*.qty'     => 'nullable|numeric|gt:0|max:100000',
            'spare_parts_used.*.unit_cost' => 'nullable|numeric|min:0|max:' . FacilityService::MAX_COST,
            'after_photo'                => 'nullable|file|mimes:jpg,jpeg,png,webp|max:5120',
            'resolution_notes'           => 'nullable|string|max:2000',
            'auto_verify'                => 'nullable|boolean',
        ]);

        if ($errMsg = SecureUploadService::validateImageFile($request->file('after_photo'))) {
            return back()->withInput()->withErrors(['after_photo' => $errMsg]);
        }

        try {
            $this->facilityService->completeWorkOrder($wo, $ctx['user'], array_merge($validated, [
                'auto_verify' => $request->boolean('auto_verify', true),
            ]), $request->file('after_photo'));

            return back()->with('success', 'Work order completion recorded.');
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function verify(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['work_order_verify', 'work_order_edit']);
        $wo = WorkOrder::findOrFail($id);
        $this->authorizeSocietyRecord($wo->society_id, $ctx);

        try {
            $this->facilityService->verifyWorkOrder($wo, $ctx['user'], $request->input('resolution_notes'));
            return back()->with('success', 'Work order verified & closed.');
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function cancel(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'work_order_delete');
        $wo = WorkOrder::findOrFail($id);
        $this->authorizeSocietyRecord($wo->society_id, $ctx);

        try {
            $this->facilityService->cancelWorkOrder($wo, $ctx['user'], $request->input('reason'));
            return back()->with('success', 'Work order cancelled.');
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function createFromTicket(Request $request, int $ticketId)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'work_order_create');
        $ticket = Ticket::findOrFail($ticketId);
        $this->authorizeSocietyRecord($ticket->society_id, $ctx);

        try {
            $wo = $this->facilityService->createWorkOrderFromTicket($ticket, $ctx['user'], $request->only([
                'asset_id', 'building_id', 'location_id', 'assigned_to', 'priority',
            ]));

            return redirect()->route($this->routePrefix . '.work-orders.show', $wo->id)
                ->with('success', "Work Order #{$wo->wo_number} created from Ticket #{$ticket->ticket_number}.");
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
