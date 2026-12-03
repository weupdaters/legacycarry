@extends($layout)

@section('title', 'Buildings & Common Areas')

@section('content')
<div class="container-fluid">
  @include('facility.partials.alerts-and-nav', [
    'pageTitle' => 'Building & Campus Hierarchy',
    'pageSubtitle' => 'Map towers, blocks, floors, and utility rooms (DG room, pump house, STP, clubhouse).',
  ])

  <div class="row g-3">
    {{-- Add Building Form --}}
    <div class="col-lg-4">
      <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white border-bottom">
          <h6 class="fw-bold mb-0"><i class="bi bi-plus-circle me-1 text-primary"></i> Add Building / Tower / Zone</h6>
        </div>
        <div class="card-body">
          <form method="POST" action="{{ route($routePrefix . '.buildings.store') }}">
            @csrf
            @if($isSuperAdmin)
              <div class="mb-3">
                <label class="form-label small fw-semibold">Society <span class="text-danger">*</span></label>
                <select name="society_id" class="form-select form-select-sm" required>
                  <option value="">-- Select Society --</option>
                  @foreach($societies as $soc)
                    <option value="{{ $soc->id }}" {{ (int)($societyId ?? 0) === (int)$soc->id ? 'selected' : '' }}>{{ $soc->name }}</option>
                  @endforeach
                </select>
              </div>
            @endif

            <div class="mb-3">
              <label class="form-label small fw-semibold">Building / Zone Name <span class="text-danger">*</span></label>
              <input type="text" name="name" class="form-control form-control-sm" placeholder="e.g. Tower A, Clubhouse, STP Plant" required>
            </div>

            <div class="row g-2 mb-3">
              <div class="col-6">
                <label class="form-label small fw-semibold">Short Code</label>
                <input type="text" name="code" class="form-control form-control-sm" placeholder="e.g. TWR-A">
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold">Floors</label>
                <input type="number" name="floors_count" class="form-control form-control-sm" value="1" min="1" max="200">
              </div>
            </div>

            <div class="mb-3">
              <label class="form-label small fw-semibold">Type <span class="text-danger">*</span></label>
              <select name="building_type" class="form-select form-select-sm" required>
                @foreach($buildingTypes as $key => $label)
                  <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
              </select>
            </div>

            <div class="mb-3">
              <label class="form-label small fw-semibold">Description</label>
              <textarea name="description" rows="2" class="form-control form-control-sm" placeholder="Optional details..."></textarea>
            </div>

            <button type="submit" class="btn btn-primary btn-sm w-100">Save Building / Zone</button>
          </form>
        </div>
      </div>
    </div>

    {{-- Buildings Tree --}}
    <div class="col-lg-8">
      @forelse($buildings as $building)
        <div class="card border-0 shadow-sm mb-3">
          <div class="card-header bg-white border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
              <h6 class="fw-bold mb-0">
                {{ $building->name }}
                @if($building->code)
                  <span class="badge bg-light text-dark border ms-1">{{ $building->code }}</span>
                @endif
                <span class="badge bg-primary-subtle text-primary ms-1">{{ $buildingTypes[$building->building_type] ?? $building->building_type }}</span>
              </h6>
              <small class="text-muted">
                {{ $building->society?->name ?? 'Society' }} • {{ $building->floors_count }} Floors •
                {{ $building->locations_count }} Common Areas • {{ $building->assets_count }} Assets
              </small>
            </div>
            <div class="d-flex gap-2">
              <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#addLocationModal{{ $building->id }}">
                <i class="bi bi-plus"></i> Add Floor / Area
              </button>
              <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editBuildingModal{{ $building->id }}" title="Edit Building">
                <i class="bi bi-pencil"></i>
              </button>
              <form method="POST" action="{{ route($routePrefix . '.buildings.destroy', $building->id) }}" onsubmit="return confirm('Delete this building?');">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
              </form>
            </div>
          </div>
          <div class="card-body">
            @if($building->locations->count() > 0)
              <div class="d-flex flex-wrap gap-2">
                @foreach($building->locations as $loc)
                  <div class="border rounded px-3 py-2 bg-light d-flex align-items-center gap-2">
                    <div>
                      <div class="fw-semibold small">{{ $loc->name }}</div>
                      <small class="text-muted">
                        {{ $areaTypes[$loc->area_type] ?? $loc->area_type }}
                        @if($loc->floor_number) • Floor {{ $loc->floor_number }} @endif
                      </small>
                    </div>
                    <button type="button" class="btn btn-sm btn-link text-secondary p-0 ms-1" data-bs-toggle="modal" data-bs-target="#editLocationModal{{ $loc->id }}" title="Edit Area">
                      <i class="bi bi-pencil-square"></i>
                    </button>
                    <form method="POST" action="{{ route($routePrefix . '.locations.destroy', $loc->id) }}" onsubmit="return confirm('Remove this area?');">
                      @csrf @method('DELETE')
                      <button type="submit" class="btn btn-sm btn-link text-danger p-0 ms-1" title="Remove"><i class="bi bi-x-circle"></i></button>
                    </form>
                  </div>

                  {{-- Edit Location Modal --}}
                  <div class="modal fade" id="editLocationModal{{ $loc->id }}" tabindex="-1">
                    <div class="modal-dialog">
                      <form method="POST" action="{{ route($routePrefix . '.locations.update', $loc->id) }}" class="modal-content">
                        @csrf @method('PUT')
                        <div class="modal-header">
                          <h6 class="modal-title fw-bold">Edit Area: {{ $loc->name }}</h6>
                          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                          <div class="mb-3">
                            <label class="form-label small fw-semibold">Area Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" value="{{ $loc->name }}" required>
                          </div>
                          <div class="row g-2 mb-3">
                            <div class="col-6">
                              <label class="form-label small fw-semibold">Area Type</label>
                              <select name="area_type" class="form-select" required>
                                @foreach($areaTypes as $k => $v)
                                  <option value="{{ $k }}" {{ $loc->area_type == $k ? 'selected' : '' }}>{{ $v }}</option>
                                @endforeach
                              </select>
                            </div>
                            <div class="col-6">
                              <label class="form-label small fw-semibold">Floor Number</label>
                              <input type="text" name="floor_number" class="form-control" value="{{ $loc->floor_number }}">
                            </div>
                          </div>
                          <div>
                            <label class="form-label small fw-semibold">Description</label>
                            <textarea name="description" rows="2" class="form-control">{{ $loc->description }}</textarea>
                          </div>
                        </div>
                        <div class="modal-footer">
                          <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
                          <button type="submit" class="btn btn-primary btn-sm">Update Area</button>
                        </div>
                      </form>
                    </div>
                  </div>
                @endforeach
              </div>
            @else
              <p class="text-muted small mb-0">No floors or common areas mapped yet. Click "Add Floor / Area" to map DG room, lobby, terrace, etc.</p>
            @endif
          </div>
        </div>

        {{-- Edit Building Modal --}}
        <div class="modal fade" id="editBuildingModal{{ $building->id }}" tabindex="-1">
          <div class="modal-dialog">
            <form method="POST" action="{{ route($routePrefix . '.buildings.update', $building->id) }}" class="modal-content">
              @csrf @method('PUT')
              <div class="modal-header">
                <h6 class="modal-title fw-bold">Edit Building: {{ $building->name }}</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
              </div>
              <div class="modal-body">
                <div class="mb-3">
                  <label class="form-label small fw-semibold">Name <span class="text-danger">*</span></label>
                  <input type="text" name="name" class="form-control" value="{{ $building->name }}" required>
                </div>
                <div class="row g-2 mb-3">
                  <div class="col-6">
                    <label class="form-label small fw-semibold">Code</label>
                    <input type="text" name="code" class="form-control" value="{{ $building->code }}">
                  </div>
                  <div class="col-6">
                    <label class="form-label small fw-semibold">Floors</label>
                    <input type="number" name="floors_count" class="form-control" value="{{ $building->floors_count }}" min="1" max="200">
                  </div>
                </div>
                <div class="row g-2 mb-3">
                  <div class="col-6">
                    <label class="form-label small fw-semibold">Type</label>
                    <select name="building_type" class="form-select" required>
                      @foreach($buildingTypes as $key => $label)
                        <option value="{{ $key }}" {{ $building->building_type == $key ? 'selected' : '' }}>{{ $label }}</option>
                      @endforeach
                    </select>
                  </div>
                  <div class="col-6">
                    <label class="form-label small fw-semibold">Status</label>
                    <select name="status" class="form-select" required>
                      <option value="active" {{ $building->status == 'active' ? 'selected' : '' }}>Active</option>
                      <option value="inactive" {{ $building->status == 'inactive' ? 'selected' : '' }}>Inactive</option>
                    </select>
                  </div>
                </div>
                <div>
                  <label class="form-label small fw-semibold">Description</label>
                  <textarea name="description" rows="2" class="form-control">{{ $building->description }}</textarea>
                </div>
              </div>
              <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Update Building</button>
              </div>
            </form>
          </div>
        </div>

        {{-- Add Location Modal --}}
        <div class="modal fade" id="addLocationModal{{ $building->id }}" tabindex="-1">
          <div class="modal-dialog">
            <form method="POST" action="{{ route($routePrefix . '.locations.store') }}" class="modal-content">
              @csrf
              <input type="hidden" name="building_id" value="{{ $building->id }}">
              <div class="modal-header">
                <h6 class="modal-title fw-bold">Add Floor / Common Area to {{ $building->name }}</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
              </div>
              <div class="modal-body">
                <div class="mb-3">
                  <label class="form-label small fw-semibold">Area Name <span class="text-danger">*</span></label>
                  <input type="text" name="name" class="form-control" placeholder="e.g. Basement 1 DG Room, Terrace Pump Area" required>
                </div>
                <div class="row g-2 mb-3">
                  <div class="col-6">
                    <label class="form-label small fw-semibold">Area Type</label>
                    <select name="area_type" class="form-select" required>
                      @foreach($areaTypes as $k => $v)
                        <option value="{{ $k }}">{{ $v }}</option>
                      @endforeach
                    </select>
                  </div>
                  <div class="col-6">
                    <label class="form-label small fw-semibold">Floor Number (Optional)</label>
                    <input type="text" name="floor_number" class="form-control" placeholder="e.g. B1, G, 4, Terrace">
                  </div>
                </div>
                <div class="mb-0">
                  <label class="form-label small fw-semibold">Description</label>
                  <textarea name="description" rows="2" class="form-control"></textarea>
                </div>
              </div>
              <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Add Area</button>
              </div>
            </form>
          </div>
        </div>
      @empty
        <div class="card border-0 shadow-sm">
          <div class="card-body text-center py-5 text-muted">
            <i class="bi bi-buildings fs-1 d-block mb-2"></i>
            No buildings or zones added yet. Add your first Tower or Common Area on the left.
          </div>
        </div>
      @endforelse

      <div class="mt-3">{{ $buildings->links() }}</div>
    </div>
  </div>
</div>
@endsection
