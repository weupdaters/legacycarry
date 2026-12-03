@extends($layout)

@section('title', 'Asset Checklists')

@section('content')
<div class="container-fluid">
  @include('facility.partials.alerts-and-nav', [
    'pageTitle' => 'Asset Inspection Checklists',
    'pageSubtitle' => 'Define daily, weekly, and monthly inspection points for staff QR rounds.',
  ])

  <div class="row g-3">
    {{-- Create Template --}}
    <div class="col-lg-5">
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white border-bottom">
          <h6 class="fw-bold mb-0"><i class="bi bi-plus-circle me-1 text-primary"></i> Create Checklist Template</h6>
        </div>
        <div class="card-body">
          <form method="POST" action="{{ route($routePrefix . '.checklists.store') }}">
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
              <label class="form-label small fw-semibold">Checklist Title <span class="text-danger">*</span></label>
              <input type="text" name="title" class="form-control form-control-sm" placeholder="e.g. Daily DG Set Morning Check" required>
            </div>

            <div class="row g-2 mb-3">
              <div class="col-md-6">
                <label class="form-label small fw-semibold">Apply to Specific Asset</label>
                <select name="asset_id" class="form-select form-select-sm">
                  <option value="">-- Or select category --</option>
                  @foreach($assets as $ast)
                    <option value="{{ $ast->id }}">{{ $ast->name }} ({{ $ast->asset_code }})</option>
                  @endforeach
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label small fw-semibold">Or Asset Category</label>
                <select name="category" class="form-select form-select-sm">
                  <option value="">-- Select Category --</option>
                  @foreach($categories as $k => $v)
                    <option value="{{ $k }}">{{ $v }}</option>
                  @endforeach
                </select>
              </div>
            </div>

            <div class="row g-2 mb-3">
              <div class="col-md-4">
                <label class="form-label small fw-semibold">Frequency</label>
                <select name="frequency" class="form-select form-select-sm" required>
                  <option value="daily">Daily</option>
                  <option value="weekly">Weekly</option>
                  <option value="monthly">Monthly</option>
                </select>
              </div>
              <div class="col-md-4 d-flex align-items-end">
                <div class="form-check">
                  <input type="checkbox" name="requires_qr_scan" value="1" class="form-check-input" id="reqQr" checked>
                  <label class="form-check-label small" for="reqQr">Require QR Scan</label>
                </div>
              </div>
              <div class="col-md-4 d-flex align-items-end">
                <div class="form-check">
                  <input type="checkbox" name="requires_photo" value="1" class="form-check-input" id="reqPhoto" checked>
                  <label class="form-check-label small" for="reqPhoto">Require Live Photo</label>
                </div>
              </div>
            </div>

            <div class="mb-2 d-flex justify-content-between align-items-center">
              <label class="form-label small fw-semibold mb-0">Inspection Questions / Readings <span class="text-danger">*</span></label>
              <button type="button" id="addChecklistItemBtn" class="btn btn-xs btn-outline-primary py-0 px-2">+ Add Item</button>
            </div>

            <div id="checklistItemsContainer" class="mb-3">
              <div class="border rounded p-2 mb-2 checklist-item-row bg-light">
                <div class="row g-2">
                  <div class="col-6">
                    <input type="text" name="items[0][label]" class="form-control form-control-sm" placeholder="e.g. Diesel Level" required>
                  </div>
                  <div class="col-3">
                    <select name="items[0][type]" class="form-select form-select-sm">
                      <option value="boolean">Yes/No</option>
                      <option value="number">Number</option>
                      <option value="text">Text</option>
                    </select>
                  </div>
                  <div class="col-3">
                    <input type="text" name="items[0][unit]" class="form-control form-control-sm" placeholder="Unit (L/V)">
                  </div>
                  <div class="col-12 d-flex justify-content-between align-items-center mt-1">
                    <div class="form-check">
                      <input type="checkbox" name="items[0][required]" value="1" class="form-check-input" checked>
                      <label class="form-check-label small">Mandatory</label>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <button type="submit" class="btn btn-primary btn-sm w-100">Save Checklist Template</button>
          </form>
        </div>
      </div>
    </div>

    {{-- Templates List --}}
    <div class="col-lg-7">
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center">
          <h6 class="fw-bold mb-0">Active & Saved Templates</h6>
          <a href="{{ route($routePrefix . '.checklists.logs', $societyId ? ['society_id' => $societyId] : []) }}" class="btn btn-sm btn-outline-dark">
            View Inspection Logs
          </a>
        </div>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th class="ps-3">Title</th>
                <th>Scope</th>
                <th>Frequency</th>
                <th>Checks</th>
                <th>Logs</th>
                <th class="text-end pe-3">Actions</th>
              </tr>
            </thead>
            <tbody>
              @forelse($checklists as $chk)
                <tr>
                  <td class="ps-3">
                    <div class="fw-bold">{{ $chk->title }}</div>
                    <small class="text-muted">
                      {{ $chk->requires_qr_scan ? 'QR Required' : 'No QR' }} • {{ $chk->requires_photo ? 'Photo Required' : 'Photo Optional' }}
                    </small>
                  </td>
                  <td>
                    @if($chk->asset)
                      <span class="badge bg-primary-subtle text-primary">{{ $chk->asset->name }}</span>
                    @else
                      <span class="badge bg-info-subtle text-info">All: {{ $categories[$chk->category] ?? $chk->category }}</span>
                    @endif
                  </td>
                  <td><span class="badge bg-secondary">{{ ucfirst($chk->frequency) }}</span></td>
                  <td>{{ count($chk->items ?? []) }}</td>
                  <td>{{ $chk->logs_count }}</td>
                  <td class="text-end pe-3">
                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editChecklistModal{{ $chk->id }}" title="Edit Checklist">
                      <i class="bi bi-pencil"></i>
                    </button>
                    <form method="POST" action="{{ route($routePrefix . '.checklists.toggle', $chk->id) }}" class="d-inline">
                      @csrf @method('PATCH')
                      <button type="submit" class="btn btn-sm btn-outline-{{ $chk->is_active ? 'success' : 'secondary' }}">
                        {{ $chk->is_active ? 'Active' : 'Paused' }}
                      </button>
                    </form>
                    <form method="POST" action="{{ route($routePrefix . '.checklists.destroy', $chk->id) }}" class="d-inline" onsubmit="return confirm('Delete checklist?');">
                      @csrf @method('DELETE')
                      <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                    </form>
                  </td>
                </tr>

                {{-- Edit Checklist Modal --}}
                <div class="modal fade" id="editChecklistModal{{ $chk->id }}" tabindex="-1">
                  <div class="modal-dialog modal-lg">
                    <form method="POST" action="{{ route($routePrefix . '.checklists.update', $chk->id) }}" class="modal-content">
                      @csrf @method('PUT')
                      <div class="modal-header">
                        <h6 class="modal-title fw-bold">Edit Checklist: {{ $chk->title }}</h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                      </div>
                      <div class="modal-body">
                        <div class="mb-3">
                          <label class="form-label small fw-semibold">Title <span class="text-danger">*</span></label>
                          <input type="text" name="title" class="form-control form-control-sm" value="{{ $chk->title }}" required>
                        </div>
                        <div class="row g-2 mb-3">
                          <div class="col-md-4">
                            <label class="form-label small fw-semibold">Specific Asset</label>
                            <select name="asset_id" class="form-select form-select-sm">
                              <option value="">-- Category-wide --</option>
                              @foreach($assets as $ast)
                                <option value="{{ $ast->id }}" {{ $chk->asset_id == $ast->id ? 'selected' : '' }}>{{ $ast->name }}</option>
                              @endforeach
                            </select>
                          </div>
                          <div class="col-md-4">
                            <label class="form-label small fw-semibold">Category</label>
                            <select name="category" class="form-select form-select-sm">
                              <option value="">-- Select --</option>
                              @foreach($categories as $k => $v)
                                <option value="{{ $k }}" {{ $chk->category == $k ? 'selected' : '' }}>{{ $v }}</option>
                              @endforeach
                            </select>
                          </div>
                          <div class="col-md-4">
                            <label class="form-label small fw-semibold">Frequency</label>
                            <select name="frequency" class="form-select form-select-sm" required>
                              @foreach(['daily', 'weekly', 'monthly'] as $freq)
                                <option value="{{ $freq }}" {{ $chk->frequency == $freq ? 'selected' : '' }}>{{ ucfirst($freq) }}</option>
                              @endforeach
                            </select>
                          </div>
                        </div>
                        <div class="d-flex gap-4 mb-3">
                          <div class="form-check">
                            <input type="checkbox" name="requires_qr_scan" value="1" class="form-check-input" {{ $chk->requires_qr_scan ? 'checked' : '' }}>
                            <label class="form-check-label small">Require QR Scan</label>
                          </div>
                          <div class="form-check">
                            <input type="checkbox" name="requires_photo" value="1" class="form-check-input" {{ $chk->requires_photo ? 'checked' : '' }}>
                            <label class="form-check-label small">Require Live Photo</label>
                          </div>
                        </div>
                        <label class="form-label small fw-semibold">Checklist Items</label>
                        @foreach(($chk->items ?? []) as $iIdx => $cItem)
                          <div class="row g-2 mb-2 border rounded p-2 bg-light">
                            <div class="col-5">
                              <input type="text" name="items[{{ $iIdx }}][label]" class="form-control form-control-sm" value="{{ $cItem['label'] ?? '' }}" required>
                            </div>
                            <div class="col-3">
                              <select name="items[{{ $iIdx }}][type]" class="form-select form-select-sm">
                                <option value="boolean" {{ ($cItem['type'] ?? '') == 'boolean' ? 'selected' : '' }}>Yes/No</option>
                                <option value="number" {{ ($cItem['type'] ?? '') == 'number' ? 'selected' : '' }}>Number</option>
                                <option value="text" {{ ($cItem['type'] ?? '') == 'text' ? 'selected' : '' }}>Text</option>
                              </select>
                            </div>
                            <div class="col-2">
                              <input type="text" name="items[{{ $iIdx }}][unit]" class="form-control form-control-sm" value="{{ $cItem['unit'] ?? '' }}" placeholder="Unit">
                            </div>
                            <div class="col-2 d-flex align-items-center">
                              <div class="form-check">
                                <input type="checkbox" name="items[{{ $iIdx }}][required]" value="1" class="form-check-input" {{ !empty($cItem['required']) ? 'checked' : '' }}>
                                <label class="form-check-label small">Req</label>
                              </div>
                            </div>
                          </div>
                        @endforeach
                      </div>
                      <div class="modal-footer">
                        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary btn-sm">Update Checklist</button>
                      </div>
                    </form>
                  </div>
                </div>
              @empty
                <tr><td colspan="6" class="text-center py-5 text-muted">No checklist templates created yet.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
        @if($checklists->hasPages())
          <div class="card-footer bg-white">{{ $checklists->links() }}</div>
        @endif
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
  let idx = 1;
  document.getElementById('addChecklistItemBtn')?.addEventListener('click', function () {
    const html = `
      <div class="border rounded p-2 mb-2 checklist-item-row bg-light">
        <div class="row g-2">
          <div class="col-6">
            <input type="text" name="items[${idx}][label]" class="form-control form-control-sm" placeholder="Question / Reading label" required>
          </div>
          <div class="col-3">
            <select name="items[${idx}][type]" class="form-select form-select-sm">
              <option value="boolean">Yes/No</option>
              <option value="number">Number</option>
              <option value="text">Text</option>
            </select>
          </div>
          <div class="col-3">
            <input type="text" name="items[${idx}][unit]" class="form-control form-control-sm" placeholder="Unit">
          </div>
          <div class="col-12 d-flex justify-content-between align-items-center mt-1">
            <div class="form-check">
              <input type="checkbox" name="items[${idx}][required]" value="1" class="form-check-input" checked>
              <label class="form-check-label small">Mandatory</label>
            </div>
            <button type="button" class="btn btn-xs btn-link text-danger p-0 remove-chk-row">Remove</button>
          </div>
        </div>
      </div>`;
    document.getElementById('checklistItemsContainer').insertAdjacentHTML('beforeend', html);
    idx++;
  });

  document.getElementById('checklistItemsContainer')?.addEventListener('click', function (e) {
    if (e.target.classList.contains('remove-chk-row')) {
      e.target.closest('.checklist-item-row').remove();
    }
  });
});
</script>
@endpush
