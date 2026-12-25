<?php

namespace App\Http\Controllers\Admin\Facility;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Facility\FacilityContextTrait;
use App\Models\FacilityAsset;
use App\Models\FacilityAssetCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AssetCategoryController extends Controller
{
    use FacilityContextTrait;

    public function index(Request $request)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['facility_asset_index', 'facility_asset_create', 'facility_asset_edit']);
        $societyId = $ctx['societyId'];

        $categories = FacilityAssetCategory::with('society')
            ->when($societyId, function ($q) use ($societyId) {
                $q->where(function ($sq) use ($societyId) {
                    $sq->whereNull('society_id')->orWhere('society_id', $societyId);
                });
            })
            ->orderByRaw('society_id IS NULL DESC')
            ->orderBy('name')
            ->get();

        return view('facility.categories.index', array_merge($ctx, [
            'categories' => $categories,
        ]));
    }

    public function store(Request $request)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['facility_asset_create', 'facility_asset_edit']);

        $validated = $request->validate([
            'society_id' => 'nullable|exists:societies,id',
            'name'       => 'required|string|max:120',
            'slug'       => 'nullable|string|max:60',
        ]);

        $targetSocietyId = $ctx['isSuperAdmin']
            ? ($validated['society_id'] ?? null)
            : $ctx['societyId'];

        $slug = Str::slug($validated['slug'] ?: $validated['name'], '_');
        if ($slug === '') {
            return back()->withInput()->with('error', 'Please provide a valid category name.');
        }

        $exists = FacilityAssetCategory::where('society_id', $targetSocietyId)
            ->where('slug', $slug)
            ->exists();
        if ($exists) {
            return back()->withInput()->with('error', "Category '{$slug}' already exists for this scope.");
        }

        FacilityAssetCategory::create([
            'society_id' => $targetSocietyId,
            'slug'       => $slug,
            'name'       => trim($validated['name']),
            'is_active'  => true,
        ]);

        return back()->with('success', 'Asset category added successfully.');
    }

    public function update(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'facility_asset_edit');

        $category = FacilityAssetCategory::findOrFail($id);
        if (!$ctx['isSuperAdmin'] && $category->society_id !== null) {
            $this->authorizeSocietyRecord($category->society_id, $ctx);
        }
        if (!$ctx['isSuperAdmin'] && $category->society_id === null) {
            abort(403, 'Only Super Admin can edit global default categories.');
        }

        $validated = $request->validate([
            'name'      => 'required|string|max:120',
            'is_active' => 'nullable|boolean',
        ]);

        $category->update([
            'name'      => trim($validated['name']),
            'is_active' => $request->has('is_active') ? (bool) $request->boolean('is_active') : $category->is_active,
        ]);

        return back()->with('success', 'Asset category updated.');
    }

    public function destroy(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'facility_asset_delete');

        $category = FacilityAssetCategory::findOrFail($id);
        if (!$ctx['isSuperAdmin']) {
            if ($category->society_id === null) {
                abort(403, 'Only Super Admin can delete global default categories.');
            }
            $this->authorizeSocietyRecord($category->society_id, $ctx);
        }

        $inUse = FacilityAsset::where('category', $category->slug)
            ->when($category->society_id, fn($q) => $q->where('society_id', $category->society_id))
            ->exists();

        if ($inUse) {
            return back()->with('error', 'Cannot delete category while assets are using it.');
        }

        $category->delete();
        return back()->with('success', 'Asset category deleted.');
    }
}
