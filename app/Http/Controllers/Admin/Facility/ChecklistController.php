<?php

namespace App\Http\Controllers\Admin\Facility;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Facility\FacilityContextTrait;
use App\Models\AssetChecklist;
use App\Models\AssetChecklistLog;
use App\Models\FacilityAsset;
use App\Services\FacilityService;
use App\Services\SecureUploadService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ChecklistController extends Controller
{
    use FacilityContextTrait;

    public function __construct(protected FacilityService $facilityService)
    {
    }

    public function index(Request $request)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['facility_checklist_index', 'facility_checklist_show']);
        $societyId = $ctx['societyId'];

        $checklists = AssetChecklist::with(['society', 'asset', 'creator'])
            ->withCount('logs')
            ->when($societyId, fn($q) => $q->where('society_id', $societyId))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $assets = FacilityAsset::when($societyId, fn($q) => $q->where('society_id', $societyId))
            ->orderBy('name')
            ->get(['id', 'society_id', 'name', 'asset_code', 'category']);

        return view('facility.checklists.index', array_merge($ctx, [
            'checklists' => $checklists,
            'assets'     => $assets,
            'categories' => FacilityAsset::allCategories($societyId),
            'staffUsers' => $this->staffUsersForSociety($societyId),
        ]));
    }

    public function store(Request $request)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'facility_checklist_create');

        $validated = $request->validate([
            'society_id'       => $ctx['isSuperAdmin'] ? 'required|exists:societies,id' : 'nullable',
            'asset_id'         => 'nullable|exists:facility_assets,id',
            'category'         => 'nullable|in:' . implode(',', array_keys(FacilityAsset::allCategories($ctx['isSuperAdmin'] ? (int) $request->input('society_id') : $ctx['societyId']))),
            'assigned_to'      => 'nullable|exists:users,id',
            'title'            => 'required|string|max:200',
            'description'      => 'nullable|string|max:1000',
            'frequency'        => 'required|in:daily,weekly,monthly',
            'items'            => 'required|array|min:1',
            'items.*.label'    => 'required|string|max:200',
            'items.*.type'     => 'required|in:boolean,number,text,select',
            'items.*.unit'     => 'nullable|string|max:30',
            'items.*.required' => 'nullable|boolean',
            'requires_photo'   => 'nullable|boolean',
            'requires_qr_scan' => 'nullable|boolean',
        ]);

        $societyId = $ctx['isSuperAdmin'] ? (int) $validated['society_id'] : (int) $ctx['societyId'];

        if (empty($validated['asset_id']) && empty($validated['category'])) {
            return back()->withInput()->with('error', 'Select either a specific Asset or an Asset Category.');
        }

        if (!empty($validated['asset_id'])) {
            $asset = FacilityAsset::findOrFail($validated['asset_id']);
            if ((int) $asset->society_id !== $societyId) {
                return back()->withInput()->with('error', 'Selected asset belongs to another society.');
            }
        }

        $items = [];
        foreach ($validated['items'] as $idx => $item) {
            $items[] = [
                'key'      => Str::slug($item['label'], '_') . '_' . ($idx + 1),
                'label'    => $item['label'],
                'type'     => $item['type'],
                'unit'     => $item['unit'] ?? null,
                'required' => !empty($item['required']),
            ];
        }

        AssetChecklist::create([
            'society_id'       => $societyId,
            'asset_id'         => $validated['asset_id'] ?? null,
            'category'         => $validated['asset_id'] ? null : ($validated['category'] ?? null),
            'title'            => $validated['title'],
            'description'      => $validated['description'] ?? null,
            'frequency'        => $validated['frequency'],
            'items'            => $items,
            'requires_photo'   => $request->boolean('requires_photo'),
            'requires_qr_scan' => $request->boolean('requires_qr_scan'),
            'is_active'        => true,
            'created_by'       => $ctx['user']->id,
            'assigned_to'      => $validated['assigned_to'] ?? null,
        ]);

        return back()->with('success', 'Checklist template created successfully.');
    }

    public function update(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'facility_checklist_edit');
        $checklist = AssetChecklist::findOrFail($id);
        $this->authorizeSocietyRecord($checklist->society_id, $ctx);

        $validated = $request->validate([
            'asset_id'         => 'nullable|exists:facility_assets,id',
            'category'         => 'nullable|in:' . implode(',', array_keys(FacilityAsset::allCategories($checklist->society_id))),
            'assigned_to'      => 'nullable|exists:users,id',
            'title'            => 'required|string|max:200',
            'description'      => 'nullable|string|max:1000',
            'frequency'        => 'required|in:daily,weekly,monthly',
            'items'            => 'required|array|min:1',
            'items.*.label'    => 'required|string|max:200',
            'items.*.type'     => 'required|in:boolean,number,text,select',
            'items.*.unit'     => 'nullable|string|max:30',
            'items.*.required' => 'nullable|boolean',
            'requires_photo'   => 'nullable|boolean',
            'requires_qr_scan' => 'nullable|boolean',
        ]);

        if (empty($validated['asset_id']) && empty($validated['category'])) {
            return back()->withInput()->with('error', 'Select either a specific Asset or an Asset Category.');
        }

        if (!empty($validated['asset_id'])) {
            $asset = FacilityAsset::findOrFail($validated['asset_id']);
            if ((int) $asset->society_id !== (int) $checklist->society_id) {
                return back()->withInput()->with('error', 'Selected asset belongs to another society.');
            }
        }

        $items = [];
        foreach ($validated['items'] as $idx => $item) {
            $items[] = [
                'key'      => Str::slug($item['label'], '_') . '_' . ($idx + 1),
                'label'    => $item['label'],
                'type'     => $item['type'],
                'unit'     => $item['unit'] ?? null,
                'required' => !empty($item['required']),
            ];
        }

        $checklist->update([
            'asset_id'         => $validated['asset_id'] ?? null,
            'category'         => !empty($validated['asset_id']) ? null : ($validated['category'] ?? null),
            'title'            => $validated['title'],
            'description'      => $validated['description'] ?? null,
            'frequency'        => $validated['frequency'],
            'items'            => $items,
            'requires_photo'   => $request->boolean('requires_photo'),
            'requires_qr_scan' => $request->boolean('requires_qr_scan'),
            'assigned_to'      => $validated['assigned_to'] ?? null,
        ]);

        return back()->with('success', 'Checklist template updated successfully.');
    }

    public function toggle(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'facility_checklist_edit');
        $checklist = AssetChecklist::findOrFail($id);
        $this->authorizeSocietyRecord($checklist->society_id, $ctx);

        $checklist->update(['is_active' => !$checklist->is_active]);

        return back()->with('success', 'Checklist status updated.');
    }

    public function destroy(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'facility_checklist_delete');
        $checklist = AssetChecklist::findOrFail($id);
        $this->authorizeSocietyRecord($checklist->society_id, $ctx);

        $checklist->delete();

        return back()->with('success', 'Checklist template deleted.');
    }

    public function logs(Request $request)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['facility_checklist_logs', 'facility_checklist_index', 'facility_checklist_show']);
        $societyId = $ctx['societyId'];

        $logs = AssetChecklistLog::with(['asset.building', 'checklist', 'inspector'])
            ->when($societyId, fn($q) => $q->where('society_id', $societyId))
            ->when($request->filled('overall_status'), fn($q) => $q->where('overall_status', $request->overall_status))
            ->when($request->filled('asset_id'), fn($q) => $q->where('asset_id', $request->asset_id))
            ->latest('inspected_at')
            ->paginate(20)
            ->withQueryString();

        $assets = FacilityAsset::when($societyId, fn($q) => $q->where('society_id', $societyId))
            ->orderBy('name')
            ->get(['id', 'name', 'asset_code']);

        return view('facility.checklists.logs', array_merge($ctx, compact('logs', 'assets')));
    }

    public function submitWebLog(Request $request, int $assetId, int $checklistId)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['facility_checklist_submit', 'facility_checklist_create']);
        $asset = FacilityAsset::findOrFail($assetId);
        $checklist = AssetChecklist::findOrFail($checklistId);
        $this->authorizeSocietyRecord($asset->society_id, $ctx);
        $this->authorizeSocietyRecord($checklist->society_id, $ctx);

        $request->validate([
            'responses'      => 'required|array',
            'overall_status' => 'required|in:ok,attention_needed,critical',
            'photo'          => 'nullable|file|mimes:jpg,jpeg,png,webp|max:5120',
            'notes'          => 'nullable|string|max:1000',
        ]);

        if ($errMsg = SecureUploadService::validateImageFile($request->file('photo'))) {
            return back()->withInput()->withErrors(['photo' => $errMsg]);
        }

        try {
            $result = $this->facilityService->submitChecklist(
                $asset,
                $checklist,
                $ctx['user'],
                [
                    'responses'      => $request->input('responses', []),
                    'overall_status' => $request->input('overall_status'),
                    'qr_scanned'     => $request->boolean('qr_scanned', true),
                    'notes'          => $request->input('notes'),
                ],
                $request->file('photo')
            );

            $msg = 'Inspection logged successfully.';
            if ($result['work_order']) {
                $msg .= " Critical issue flagged — Work Order #{$result['work_order']->wo_number} auto-created.";
            }

            return back()->with('success', $msg);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
