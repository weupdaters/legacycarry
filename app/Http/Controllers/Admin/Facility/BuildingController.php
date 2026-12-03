<?php

namespace App\Http\Controllers\Admin\Facility;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Facility\FacilityContextTrait;
use App\Models\FacilityBuilding;
use App\Models\FacilityLocation;
use Illuminate\Http\Request;

class BuildingController extends Controller
{
    use FacilityContextTrait;

    public function index(Request $request)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['facility_building_index', 'facility_building_show']);
        $societyId = $ctx['societyId'];

        $buildings = FacilityBuilding::with(['society', 'locations' => fn($q) => $q->orderBy('name')])
            ->withCount(['locations', 'assets'])
            ->when($societyId, fn($q) => $q->where('society_id', $societyId))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('facility.buildings.index', array_merge($ctx, [
            'buildings'     => $buildings,
            'buildingTypes' => FacilityBuilding::TYPES,
            'areaTypes'     => FacilityLocation::AREA_TYPES,
        ]));
    }

    public function store(Request $request)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'facility_building_create');

        $validated = $request->validate([
            'society_id'    => $ctx['isSuperAdmin'] ? 'required|exists:societies,id' : 'nullable',
            'name'          => 'required|string|max:150',
            'code'          => 'nullable|string|max:50',
            'building_type' => 'required|in:' . implode(',', array_keys(FacilityBuilding::TYPES)),
            'floors_count'  => 'nullable|integer|min:1|max:200',
            'description'   => 'nullable|string|max:1000',
            'status'        => 'nullable|in:active,inactive',
        ]);

        $targetSocietyId = $ctx['isSuperAdmin'] ? (int) $validated['society_id'] : (int) $ctx['societyId'];

        FacilityBuilding::create([
            'society_id'    => $targetSocietyId,
            'name'          => $validated['name'],
            'code'          => $validated['code'] ?? null,
            'building_type' => $validated['building_type'],
            'floors_count'  => $validated['floors_count'] ?? 1,
            'description'   => $validated['description'] ?? null,
            'status'        => $validated['status'] ?? 'active',
        ]);

        return back()->with('success', 'Building / Zone added successfully.');
    }

    public function update(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'facility_building_edit');
        $building = FacilityBuilding::findOrFail($id);
        $this->authorizeSocietyRecord($building->society_id, $ctx);

        $validated = $request->validate([
            'name'          => 'required|string|max:150',
            'code'          => 'nullable|string|max:50',
            'building_type' => 'required|in:' . implode(',', array_keys(FacilityBuilding::TYPES)),
            'floors_count'  => 'nullable|integer|min:1|max:200',
            'description'   => 'nullable|string|max:1000',
            'status'        => 'required|in:active,inactive',
        ]);

        $building->update($validated);

        return back()->with('success', 'Building updated successfully.');
    }

    public function destroy(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'facility_building_delete');
        $building = FacilityBuilding::findOrFail($id);
        $this->authorizeSocietyRecord($building->society_id, $ctx);

        $building->delete();

        return back()->with('success', 'Building deleted successfully.');
    }

    public function storeLocation(Request $request)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'facility_building_create');

        $validated = $request->validate([
            'building_id'  => 'required|exists:facility_buildings,id',
            'name'         => 'required|string|max:150',
            'floor_number' => 'nullable|string|max:30',
            'area_type'    => 'required|in:' . implode(',', array_keys(FacilityLocation::AREA_TYPES)),
            'description'  => 'nullable|string|max:500',
        ]);

        $building = FacilityBuilding::findOrFail($validated['building_id']);
        $this->authorizeSocietyRecord($building->society_id, $ctx);

        FacilityLocation::create([
            'society_id'   => $building->society_id,
            'building_id'  => $building->id,
            'name'         => $validated['name'],
            'floor_number' => $validated['floor_number'] ?? null,
            'area_type'    => $validated['area_type'],
            'description'  => $validated['description'] ?? null,
            'status'       => 'active',
        ]);

        return back()->with('success', 'Floor / Common Area added successfully.');
    }

    public function updateLocation(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'facility_building_edit');
        $location = FacilityLocation::findOrFail($id);
        $this->authorizeSocietyRecord($location->society_id, $ctx);

        $validated = $request->validate([
            'name'         => 'required|string|max:150',
            'floor_number' => 'nullable|string|max:30',
            'area_type'    => 'required|in:' . implode(',', array_keys(FacilityLocation::AREA_TYPES)),
            'description'  => 'nullable|string|max:500',
        ]);

        $location->update($validated);

        return back()->with('success', 'Floor / Common Area updated successfully.');
    }

    public function destroyLocation(Request $request, int $id)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, 'facility_building_delete');
        $location = FacilityLocation::findOrFail($id);
        $this->authorizeSocietyRecord($location->society_id, $ctx);

        $location->delete();

        return back()->with('success', 'Location removed.');
    }

    public function locationsAjax(Request $request, int $buildingId)
    {
        $ctx = $this->resolveFacilityContext($request);
        $building = FacilityBuilding::findOrFail($buildingId);
        $this->authorizeSocietyRecord($building->society_id, $ctx);

        return response()->json(
            $building->locations()->orderBy('name')->get(['id', 'name', 'floor_number', 'area_type'])
        );
    }
}
