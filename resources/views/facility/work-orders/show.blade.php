@extends($layout)

@section('title', 'Work Order #' . $wo->wo_number)

@section('content')
<div class="container-fluid">
  @include('facility.partials.alerts-and-nav', [
    'pageTitle' => 'Work Order #' . $wo->wo_number,
    'pageSubtitle' => $wo->title,
    'hideSocietyFilter' => true,
  ])

  <div class="row g-3">
    {{-- Left: Details, Completion Form, Timeline --}}
    <div class="col-lg-8">
      <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center">
          <h6 class="fw-bold mb-0">Work Order Details</h6>
          <span class="badge bg-primary fs-6">{{ ucfirst(str_replace('_', ' ', $wo->status)) }}</span>
        </div>
        <div class="card-body">
          <p class="mb-3">{{ $wo->description ?: 'No detailed description provided.' }}</p>

          <div class="row g-2 small mb-3">
            <div class="col-md-4"><strong>Society:</strong> {{ $wo->society?->name ?? 'N/A' }}</div>
            <div class="col-md-4"><strong>Building:</strong> {{ $wo->building?->name ?? '-' }}</div>
            <div class="col-md-4"><strong>Asset:</strong>
              @if($wo->asset)
                <a href="{{ route($routePrefix . '.assets.show', $wo->asset_id) }}">{{ $wo->asset->name }}</a>
              @else
                General
              @endif
            </div>
            <div class="col-md-4"><strong>Started At:</strong> {{ optional($wo->started_at)->format('d M Y, h:i A') ?? '-' }}</div>
            <div class="col-md-4"><strong>Completed At:</strong> {{ optional($wo->completed_at)->format('d M Y, h:i A') ?? '-' }}</div>
            <div class="col-md-4"><strong>Verified At:</strong> {{ optional($wo->verified_at)->format('d M Y, h:i A') ?? '-' }}</div>
          </div>

          @if($wo->before_photo_url || $wo->after_photo_url)
            <div class="row g-2 border-top pt-3">
              @if($wo->before_photo_url)
                <div class="col-md-6">
                  <div class="small fw-semibold mb-1">Before Photo</div>
                  <a href="{{ $wo->before_photo_url }}" target="_blank">
                    <img src="{{ $wo->before_photo_url }}" class="img-fluid rounded border" style="max-height: 180px;">
                  </a>
                </div>
              @endif
              @if($wo->after_photo_url)
                <div class="col-md-6">
                  <div class="small fw-semibold mb-1">After Photo</div>
                  <a href="{{ $wo->after_photo_url }}" target="_blank">
                    <img src="{{ $wo->after_photo_url }}" class="img-fluid rounded border" style="max-height: 180px;">
                  </a>
                </div>
              @endif
            </div>
          @endif

          @if(!empty($wo->spare_parts_used) || (float)$wo->total_cost > 0)
            <div class="border-top pt-3 mt-3">
              <h6 class="fw-bold small">Cost & Spare Parts Summary</h6>
              @if(!empty($wo->spare_parts_used))
                <table class="table table-sm table-bordered mb-2">
                  <thead class="table-light">
                    <tr><th>Part Name</th><th>Qty</th><th>Unit Cost</th><th>Total</th></tr>
                  </thead>
                  <tbody>
                    @foreach($wo->spare_parts_used as $part)
                      <tr>
                        <td>{{ $part['name'] }}</td>
                        <td>{{ $part['qty'] }}</td>
                        <td>₹{{ number_format((float)$part['unit_cost'], 2) }}</td>
                        <td>₹{{ number_format((float)($part['line_total'] ?? ($part['qty'] * $part['unit_cost'])), 2) }}</td>
                      </tr>
                    @endforeach
                  </tbody>
                </table>
              @endif
              <div class="d-flex gap-4 small">
                <span>Labor: <strong>₹{{ number_format((float)$wo->labor_cost, 2) }}</strong></span>
                <span>Parts: <strong>₹{{ number_format((float)$wo->parts_cost, 2) }}</strong></span>
                <span class="text-primary">Total: <strong>₹{{ number_format((float)$wo->total_cost, 2) }}</strong></span>
              </div>
            </div>
          @endif

          @if($wo->resolution_notes)
            <div class="alert alert-success mt-3 mb-0 small">
              <strong>Resolution Notes:</strong> {{ $wo->resolution_notes }}
            </div>
          @endif
        </div>
      </div>

      {{-- Complete & Spare Parts Form (when not completed/cancelled) --}}
      @if(!in_array($wo->status, ['completed', 'cancelled']))
        <div class="card border-0 shadow-sm mb-3">
          <div class="card-header bg-white border-bottom">
            <h6 class="fw-bold mb-0"><i class="bi bi-check2-square me-1 text-success"></i> Record Completion, Spare Parts & Costs</h6>
          </div>
          <div class="card-body">
            <form method="POST" action="{{ route($routePrefix . '.work-orders.complete', $wo->id) }}" enctype="multipart/form-data">
              @csrf
              <div class="mb-3">
                <div class="d-flex justify-content-between align-items-center mb-2">
                  <label class="form-label small fw-semibold mb-0">Spare Parts Replaced (Optional)</label>
                  <button type="button" id="addPartBtn" class="btn btn-xs btn-outline-primary py-0 px-2">+ Add Part</button>
                </div>
                <div id="partsContainer"></div>
              </div>

              <div class="row g-2 mb-3">
                <div class="col-md-4">
                  <label class="form-label small fw-semibold">Labor / Vendor Cost (₹)</label>
                  <input type="number" step="0.01" name="labor_cost" class="form-control form-control-sm" value="{{ $wo->labor_cost }}">
                </div>
                <div class="col-md-4">
                  <label class="form-label small fw-semibold">After Photo</label>
                  <input type="file" name="after_photo" class="form-control form-control-sm" accept="image/*">
                </div>
                <div class="col-md-4 d-flex align-items-end">
                  <div class="form-check">
                    <input type="checkbox" name="auto_verify" value="1" class="form-check-input" id="autoVerifyCheck" checked>
                    <label class="form-check-label small" for="autoVerifyCheck">Verify & Close immediately</label>
                  </div>
                </div>
              </div>

              <div class="mb-3">
                <label class="form-label small fw-semibold">Resolution Notes</label>
                <textarea name="resolution_notes" rows="2" class="form-control form-control-sm" placeholder="Describe work done & testing confirmation..."></textarea>
              </div>

              <button type="submit" class="btn btn-success btn-sm">Submit Completion</button>
            </form>
          </div>
        </div>
      @endif

      {{-- Activity Timeline --}}
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white border-bottom">
          <h6 class="fw-bold mb-0"><i class="bi bi-clock-history me-1"></i> Audit Timeline</h6>
        </div>
        <div class="card-body p-0">
          <ul class="list-group list-group-flush">
            @foreach($wo->logs as $log)
              <li class="list-group-item d-flex justify-content-between align-items-start">
                <div>
                  <span class="badge bg-light text-dark border text-uppercase">{{ $log->action }}</span>
                  <span class="small ms-2">{{ $log->notes }}</span>
                  <div class="small text-muted mt-1">By: {{ $log->user?->name ?? 'System' }}</div>
                </div>
                <small class="text-muted">{{ $log->created_at->format('d M, h:i A') }}</small>
              </li>
            @endforeach
          </ul>
        </div>
      </div>
    </div>

    {{-- Right: Quick Actions & Assignment --}}
    <div class="col-lg-4">
      @if(!in_array($wo->status, ['completed', 'cancelled']))
        <div class="card border-0 shadow-sm mb-3">
          <div class="card-header bg-white border-bottom">
            <h6 class="fw-bold mb-0">Quick Status Actions</h6>
          </div>
          <div class="card-body d-grid gap-2">
            @if(in_array($wo->status, ['open', 'assigned']))
              <form method="POST" action="{{ route($routePrefix . '.work-orders.start', $wo->id) }}">
                @csrf
                <button type="submit" class="btn btn-primary btn-sm w-100"><i class="bi bi-play-fill me-1"></i> Start Work</button>
              </form>
            @endif

            @if($wo->status === 'pending_verification')
              <form method="POST" action="{{ route($routePrefix . '.work-orders.verify', $wo->id) }}">
                @csrf
                <button type="submit" class="btn btn-success btn-sm w-100"><i class="bi bi-patch-check me-1"></i> Verify & Close Work Order</button>
              </form>
            @endif

            <form method="POST" action="{{ route($routePrefix . '.work-orders.cancel', $wo->id) }}" onsubmit="return confirm('Cancel this work order?');">
              @csrf
              <button type="submit" class="btn btn-outline-danger btn-sm w-100">Cancel Work Order</button>
            </form>
            <button type="button" class="btn btn-outline-secondary btn-sm w-100" data-bs-toggle="modal" data-bs-target="#editWoModal">
              <i class="bi bi-pencil me-1"></i> Edit Work Order Details
            </button>
          </div>
        </div>

        <div class="modal fade" id="editWoModal" tabindex="-1">
          <div class="modal-dialog">
            <form method="POST" action="{{ route($routePrefix . '.work-orders.update', $wo->id) }}" class="modal-content">
              @csrf @method('PUT')
              <div class="modal-header">
                <h6 class="modal-title fw-bold">Edit Work Order #{{ $wo->wo_number }}</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
              </div>
              <div class="modal-body">
                <div class="mb-2">
                  <label class="form-label small fw-semibold">Title</label>
                  <input type="text" name="title" class="form-control form-control-sm" value="{{ $wo->title }}" required>
                </div>
                <div class="row g-2 mb-2">
                  <div class="col-6">
                    <label class="form-label small fw-semibold">Priority</label>
                    <select name="priority" class="form-select form-select-sm" required>
                      @foreach(['low', 'medium', 'high', 'urgent'] as $p)
                        <option value="{{ $p }}" {{ $wo->priority == $p ? 'selected' : '' }}>{{ ucfirst($p) }}</option>
                      @endforeach
                    </select>
                  </div>
                  <div class="col-6">
                    <label class="form-label small fw-semibold">Type</label>
                    <select name="work_type" class="form-select form-select-sm" required>
                      @foreach(($workTypes ?? []) as $k => $v)
                        <option value="{{ $k }}" {{ $wo->work_type == $k ? 'selected' : '' }}>{{ $v }}</option>
                      @endforeach
                    </select>
                  </div>
                </div>
                <div class="row g-2 mb-2">
                  <div class="col-6">
                    <label class="form-label small fw-semibold">Asset</label>
                    <select name="asset_id" class="form-select form-select-sm">
                      <option value="">-- General --</option>
                      @foreach(($assets ?? []) as $ast)
                        <option value="{{ $ast->id }}" {{ $wo->asset_id == $ast->id ? 'selected' : '' }}>{{ $ast->name }}</option>
                      @endforeach
                    </select>
                  </div>
                  <div class="col-6">
                    <label class="form-label small fw-semibold">Building</label>
                    <select name="building_id" class="form-select form-select-sm">
                      <option value="">-- Select --</option>
                      @foreach(($buildings ?? []) as $bld)
                        <option value="{{ $bld->id }}" {{ $wo->building_id == $bld->id ? 'selected' : '' }}>{{ $bld->name }}</option>
                      @endforeach
                    </select>
                  </div>
                </div>
                <div>
                  <label class="form-label small fw-semibold">Description</label>
                  <textarea name="description" rows="3" class="form-control form-control-sm">{{ $wo->description }}</textarea>
                </div>
              </div>
              <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Update Work Order</button>
              </div>
            </form>
          </div>
        </div>

        <div class="card border-0 shadow-sm mb-3">
          <div class="card-header bg-white border-bottom">
            <h6 class="fw-bold mb-0">Assign Staff / Vendor</h6>
          </div>
          <div class="card-body">
            <form method="POST" action="{{ route($routePrefix . '.work-orders.assign', $wo->id) }}">
              @csrf
              <div class="mb-2">
                <label class="form-label small fw-semibold">In-House Staff</label>
                <select name="assigned_to" class="form-select form-select-sm">
                  <option value="">-- Select Staff --</option>
                  @foreach($staffUsers as $staff)
                    <option value="{{ $staff->id }}" {{ $wo->assigned_to == $staff->id ? 'selected' : '' }}>{{ $staff->name }}</option>
                  @endforeach
                </select>
              </div>
              <div class="mb-2">
                <label class="form-label small fw-semibold">External Vendor Name</label>
                <input type="text" name="vendor_name" class="form-control form-control-sm" value="{{ $wo->vendor_name }}">
              </div>
              <div class="mb-3">
                <label class="form-label small fw-semibold">Vendor Phone</label>
                <input type="text" name="vendor_phone" class="form-control form-control-sm" value="{{ $wo->vendor_phone }}">
              </div>
              <button type="submit" class="btn btn-outline-primary btn-sm w-100">Update Assignment</button>
            </form>
          </div>
        </div>
      @endif
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
  let partIdx = 0;
  document.getElementById('addPartBtn')?.addEventListener('click', function () {
    const html = `
      <div class="row g-2 mb-2 part-row">
        <div class="col-5"><input type="text" name="spare_parts_used[${partIdx}][name]" class="form-control form-control-sm" placeholder="Part name" required></div>
        <div class="col-3"><input type="number" name="spare_parts_used[${partIdx}][qty]" class="form-control form-control-sm" value="1" min="1"></div>
        <div class="col-3"><input type="number" step="0.01" name="spare_parts_used[${partIdx}][unit_cost]" class="form-control form-control-sm" placeholder="₹ Cost"></div>
        <div class="col-1"><button type="button" class="btn btn-sm btn-outline-danger remove-part">×</button></div>
      </div>`;
    document.getElementById('partsContainer').insertAdjacentHTML('beforeend', html);
    partIdx++;
  });
  document.getElementById('partsContainer')?.addEventListener('click', function (e) {
    if (e.target.classList.contains('remove-part')) {
      e.target.closest('.part-row').remove();
    }
  });
});
</script>
@endpush
