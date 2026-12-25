<?php

namespace App\Http\Controllers\Admin\Facility;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Facility\FacilityContextTrait;
use App\Models\FacilityAsset;
use App\Models\FacilityBuilding;
use App\Models\FacilityLocation;
use App\Services\FacilityService;
use App\Services\QrCodeService;
use App\Services\SecureUploadService;
use Illuminate\Http\Request;
use InvalidArgumentException;

class AssetController extends Controller
{
    use FacilityContextTrait;

    public function __construct(
        protected FacilityService $facilityService,
        protected QrCodeService $qrService
    ) {
    }

    public function index(Request $request)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['facility_asset_index', 'facility_asset_show']);
        $societyId = $ctx['societyId'];

        $query = FacilityAsset::with(['society', 'building', 'location'])
            ->when($societyId, fn($q) => $q->where('society_id', $societyId))
            ->when($request->filled('building_id'), fn($q) => $q->where('building_id', $request->building_id))
            ->when($request->filled('category'), fn($q) => $q->where('category', $request->category))
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->when($request->filled('search'), function ($q) use ($request) {
                $s = trim($request->search);
                $q->where(function ($sq) use ($s) {
                    $sq->where('name', 'LIKE', "%{$s}%")
                       ->orWhere('asset_code', 'LIKE', "%{$s}%")
                       ->orWhere('serial_number', 'LIKE', "%{$s}%")
                       ->orWhere('brand', 'LIKE', "%{$s}%");
                });
            })
            ->latest();

        $assets = $query->paginate(15)->withQueryString();

        $qrDataUris = [];
        foreach ($assets as $asset) {
            $qrDataUris[$asset->id] = $this->qrService->renderDataUri($asset->qr_payload, 4);
        }

        $buildings = FacilityBuilding::when($societyId, fn($q) => $q->where('society_id', $societyId))
            ->orderBy('name')
            ->get();

        return view('facility.assets.index', array_merge($ctx, [
            'assets'     => $assets,
            'qrDataUris' => $qrDataUris,
            'buildings'  => $buildings,
            'categories' => FacilityAsset::allCategories($societyId),
            'statuses'   => FacilityAsset::STATUSES,
        ]));
    }

    public function create(Request $request)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'facility_asset_create');
        $societyId = $ctx['societyId'];

        $buildings = FacilityBuilding::with('locations')
            ->when($societyId, fn($q) => $q->where('society_id', $societyId))
            ->orderBy('name')
            ->get();

        return view('facility.assets.form', array_merge($ctx, [
            'asset'      => new FacilityAsset(['status' => 'active']),
            'buildings'  => $buildings,
            'categories' => FacilityAsset::allCategories($societyId),
            'statuses'   => FacilityAsset::STATUSES,
            'isEdit'     => false,
        ]));
    }

    public function store(Request $request)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'facility_asset_create');

        $validated = $request->validate([
            'society_id'       => $ctx['isSuperAdmin'] ? 'required|exists:societies,id' : 'nullable',
            'building_id'      => 'nullable|exists:facility_buildings,id',
            'location_id'      => 'nullable|exists:facility_locations,id',
            'name'             => 'required|string|max:200',
            'asset_code'       => 'nullable|string|max:60|unique:facility_assets,asset_code',
            'category'         => 'required|in:' . implode(',', array_keys(FacilityAsset::allCategories($ctx['isSuperAdmin'] ? (int) $request->input('society_id') : $ctx['societyId']))),
            'brand'            => 'nullable|string|max:100',
            'model_number'     => 'nullable|string|max:100',
            'serial_number'    => 'nullable|string|max:120',
            'purchase_date'    => 'nullable|date',
            'purchase_cost'    => 'nullable|numeric|min:0|max:' . FacilityService::MAX_COST,
            'warranty_expiry'  => 'nullable|date',
            'amc_vendor_name'  => 'nullable|string|max:150',
            'amc_vendor_phone' => 'nullable|string|max:40',
            'amc_vendor_email' => 'nullable|email|max:150',
            'amc_start_date'   => 'nullable|date',
            'amc_end_date'     => 'nullable|date',
            'status'           => 'required|in:' . implode(',', array_keys(FacilityAsset::STATUSES)),
            'invoice'          => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:5120',
            'photo'            => 'nullable|file|mimes:jpg,jpeg,png,webp|max:5120',
            'notes'            => 'nullable|string|max:2000',
        ]);

        if ($errMsg = SecureUploadService::validateImageFile($request->file('photo'))) {
            return back()->withInput()->withErrors(['photo' => $errMsg]);
        }
        if ($errMsg = SecureUploadService::validateImageOrPdfFile($request->file('invoice'))) {
            return back()->withInput()->withErrors(['invoice' => $errMsg]);
        }

        $societyId = $ctx['isSuperAdmin'] ? (int) $validated['society_id'] : (int) $ctx['societyId'];

        try {
            $hierarchy = FacilityService::validateHierarchy(
                $societyId,
                !empty($validated['building_id']) ? (int) $validated['building_id'] : null,
                !empty($validated['location_id']) ? (int) $validated['location_id'] : null,
                null
            );
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $assetCode = !empty($validated['asset_code'])
            ? $validated['asset_code']
            : $this->facilityService->generateAssetCode($societyId, $validated['category']);

        $invoicePath = $request->hasFile('invoice') ? $request->file('invoice')->store('facility/invoices', 'public') : null;
        $photoPath = $request->hasFile('photo') ? $request->file('photo')->store('facility/assets', 'public') : null;

        $asset = FacilityAsset::create([
            'society_id'       => $societyId,
            'building_id'      => $hierarchy['building_id'],
            'location_id'      => $hierarchy['location_id'],
            'asset_code'       => $assetCode,
            'qr_token'         => $this->facilityService->generateQrToken(),
            'name'             => $validated['name'],
            'category'         => $validated['category'],
            'brand'            => $validated['brand'] ?? null,
            'model_number'     => $validated['model_number'] ?? null,
            'serial_number'    => $validated['serial_number'] ?? null,
            'purchase_date'    => $validated['purchase_date'] ?? null,
            'purchase_cost'    => $validated['purchase_cost'] ?? null,
            'warranty_expiry'  => $validated['warranty_expiry'] ?? null,
            'amc_vendor_name'  => $validated['amc_vendor_name'] ?? null,
            'amc_vendor_phone' => $validated['amc_vendor_phone'] ?? null,
            'amc_vendor_email' => $validated['amc_vendor_email'] ?? null,
            'amc_start_date'   => $validated['amc_start_date'] ?? null,
            'amc_end_date'     => $validated['amc_end_date'] ?? null,
            'status'           => $validated['status'],
            'invoice_path'     => $invoicePath,
            'photo_path'       => $photoPath,
            'notes'            => $validated['notes'] ?? null,
        ]);

        return redirect()->route($this->routePrefix . '.assets.show', $asset->id)
            ->with('success', "Asset {$asset->asset_code} created with QR tag.");
    }

    public function show(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['facility_asset_show', 'facility_asset_index']);
        $asset = FacilityAsset::with([
            'society',
            'building',
            'location',
            'checklistLogs.checklist',
            'checklistLogs.inspector',
            'preventiveMaintenances.assignee',
            'workOrders.assignee',
        ])->findOrFail($id);

        $this->authorizeSocietyRecord($asset->society_id, $ctx);

        $qrDataUri = $this->qrService->renderDataUri($asset->qr_payload, 7);
        $applicableChecklists = $this->facilityService->getChecklistsForAsset($asset);

        return view('facility.assets.show', array_merge($ctx, [
            'asset'                => $asset,
            'qrDataUri'            => $qrDataUri,
            'applicableChecklists' => $applicableChecklists,
            'categories'           => FacilityAsset::allCategories($asset->society_id),
            'statuses'             => FacilityAsset::STATUSES,
        ]));
    }

    public function edit(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'facility_asset_edit');
        $asset = FacilityAsset::findOrFail($id);
        $this->authorizeSocietyRecord($asset->society_id, $ctx);

        $buildings = FacilityBuilding::with('locations')
            ->where('society_id', $asset->society_id)
            ->orderBy('name')
            ->get();

        return view('facility.assets.form', array_merge($ctx, [
            'asset'      => $asset,
            'buildings'  => $buildings,
            'categories' => FacilityAsset::allCategories($asset->society_id),
            'statuses'   => FacilityAsset::STATUSES,
            'isEdit'     => true,
        ]));
    }

    public function update(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'facility_asset_edit');
        $asset = FacilityAsset::findOrFail($id);
        $this->authorizeSocietyRecord($asset->society_id, $ctx);

        $validated = $request->validate([
            'building_id'      => 'nullable|exists:facility_buildings,id',
            'location_id'      => 'nullable|exists:facility_locations,id',
            'name'             => 'required|string|max:200',
            'category'         => 'required|in:' . implode(',', array_keys(FacilityAsset::allCategories($asset->society_id))),
            'brand'            => 'nullable|string|max:100',
            'model_number'     => 'nullable|string|max:100',
            'serial_number'    => 'nullable|string|max:120',
            'purchase_date'    => 'nullable|date',
            'purchase_cost'    => 'nullable|numeric|min:0|max:' . FacilityService::MAX_COST,
            'warranty_expiry'  => 'nullable|date',
            'amc_vendor_name'  => 'nullable|string|max:150',
            'amc_vendor_phone' => 'nullable|string|max:40',
            'amc_vendor_email' => 'nullable|email|max:150',
            'amc_start_date'   => 'nullable|date',
            'amc_end_date'     => 'nullable|date',
            'status'           => 'required|in:' . implode(',', array_keys(FacilityAsset::STATUSES)),
            'invoice'          => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:5120',
            'photo'            => 'nullable|file|mimes:jpg,jpeg,png,webp|max:5120',
            'notes'            => 'nullable|string|max:2000',
        ]);

        if ($errMsg = SecureUploadService::validateImageFile($request->file('photo'))) {
            return back()->withInput()->withErrors(['photo' => $errMsg]);
        }
        if ($errMsg = SecureUploadService::validateImageOrPdfFile($request->file('invoice'))) {
            return back()->withInput()->withErrors(['invoice' => $errMsg]);
        }

        try {
            $hierarchy = FacilityService::validateHierarchy(
                (int) $asset->society_id,
                !empty($validated['building_id']) ? (int) $validated['building_id'] : null,
                !empty($validated['location_id']) ? (int) $validated['location_id'] : null,
                null
            );
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $updateData = collect($validated)->except(['invoice', 'photo'])->toArray();
        $updateData['building_id'] = $hierarchy['building_id'];
        $updateData['location_id'] = $hierarchy['location_id'];
        if ($request->hasFile('invoice')) {
            $updateData['invoice_path'] = $request->file('invoice')->store('facility/invoices', 'public');
        }
        if ($request->hasFile('photo')) {
            $updateData['photo_path'] = $request->file('photo')->store('facility/assets', 'public');
        }

        $asset->update($updateData);

        return redirect()->route($this->routePrefix . '.assets.show', $asset->id)
            ->with('success', 'Asset updated successfully.');
    }

    public function destroy(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'facility_asset_delete');
        $asset = FacilityAsset::findOrFail($id);
        $this->authorizeSocietyRecord($asset->society_id, $ctx);

        $asset->delete();

        return redirect()->route($this->routePrefix . '.assets.index')
            ->with('success', 'Asset deleted.');
    }

    public function downloadQrSvg(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['facility_asset_qr', 'facility_asset_show', 'facility_asset_index']);
        $asset = FacilityAsset::findOrFail($id);
        $this->authorizeSocietyRecord($asset->society_id, $ctx);

        $svg = $this->qrService->renderSvg($asset->qr_payload, 10);
        $filename = 'QR_' . preg_replace('/[^A-Za-z0-9\-_]/', '_', $asset->asset_code) . '.svg';

        return response($svg, 200, [
            'Content-Type'            => 'image/svg+xml',
            'Content-Disposition'     => 'attachment; filename="' . $filename . '"',
            'X-Content-Type-Options'  => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'",
        ]);
    }

    public function printQrSheet(Request $request)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['facility_asset_qr', 'facility_asset_index']);
        $societyId = $ctx['societyId'];

        $assetIds = $request->input('asset_ids');
        $query = FacilityAsset::with(['society', 'building', 'location'])
            ->when($societyId, fn($q) => $q->where('society_id', $societyId))
            ->when($request->filled('building_id'), fn($q) => $q->where('building_id', $request->building_id))
            ->when(!empty($assetIds) && is_array($assetIds), fn($q) => $q->whereIn('id', $assetIds))
            ->orderBy('asset_code');

        $assets = $query->get();

        $qrDataUris = [];
        foreach ($assets as $asset) {
            $qrDataUris[$asset->id] = $this->qrService->renderDataUri($asset->qr_payload, 6);
        }

        return view('facility.assets.print-qr', array_merge($ctx, compact('assets', 'qrDataUris')));
    }

    public function regenerateQr(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['facility_asset_qr', 'facility_asset_edit']);
        $asset = FacilityAsset::findOrFail($id);
        $this->authorizeSocietyRecord($asset->society_id, $ctx);

        $asset->update(['qr_token' => $this->facilityService->generateQrToken()]);

        return back()->with('success', 'QR token regenerated. Remember to reprint the asset sticker.');
    }
}
