@extends($layout)

@section('title', 'Asset Profile: ' . $asset->name)

@section('content')
<div class="container-fluid">
  @include('facility.partials.alerts-and-nav', [
    'pageTitle' => $asset->name . ' (' . $asset->asset_code . ')',
    'pageSubtitle' => ($asset->society?->name ?? '') . ' • ' . ($asset->building?->name ?? 'General') . ($asset->location ? ' / ' . $asset->location->name : ''),
    'hideSocietyFilter' => true,
  ])

  <div class="row g-3">
    {{-- Left: QR Sticker & Metadata --}}
    <div class="col-lg-4">
      <div class="card border-0 shadow-sm mb-3 text-center">
        <div class="card-header bg-white border-bottom">
          <h6 class="fw-bold mb-0"><i class="bi bi-qr-code me-1"></i> Asset QR Tag</h6>
        </div>
        <div class="card-body">
          <img src="{{ $qrDataUri }}" alt="Asset QR Code" class="img-fluid border rounded p-2 bg-white mb-2" style="max-width: 210px;">
          <div class="fw-bold text-primary">{{ $asset->asset_code }}</div>
          <small class="text-muted d-block mb-3">Payload: <code>{{ $asset->qr_payload }}</code></small>

          <div class="d-grid gap-2">
            <a href="{{ route($routePrefix . '.assets.qr-download', $asset->id) }}" class="btn btn-dark btn-sm">
              <i class="bi bi-download me-1"></i> Download QR Sticker (SVG)
            </a>
            <a href="{{ route($routePrefix . '.assets.print-qr', ['asset_ids' => [$asset->id]]) }}" target="_blank" class="btn btn-outline-primary btn-sm">
              <i class="bi bi-printer me-1"></i> Print Sticker
            </a>
            <form method="POST" action="{{ route($routePrefix . '.assets.regenerate-qr', $asset->id) }}" onsubmit="return confirm('Regenerate QR? Old printed sticker will stop working.');">
              @csrf
              <button type="submit" class="btn btn-outline-warning btn-sm w-100"><i class="bi bi-arrow-repeat me-1"></i> Regenerate QR</button>
            </form>
          </div>
        </div>
      </div>

      <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center">
          <h6 class="fw-bold mb-0">Specifications & AMC</h6>
          <a href="{{ route($routePrefix . '.assets.edit', $asset->id) }}" class="btn btn-sm btn-outline-secondary">Edit</a>
        </div>
        <div class="card-body">
          <ul class="list-unstyled small mb-0">
            <li class="py-2 border-bottom d-flex justify-content-between">
              <span class="text-muted">Category:</span>
              <span class="fw-semibold">{{ $categories[$asset->category] ?? $asset->category }}</span>
            </li>
            <li class="py-2 border-bottom d-flex justify-content-between">
              <span class="text-muted">Status:</span>
              <span class="badge bg-primary-subtle text-primary">{{ $statuses[$asset->status] ?? $asset->status }}</span>
            </li>
            <li class="py-2 border-bottom d-flex justify-content-between">
              <span class="text-muted">Brand / Model:</span>
              <span>{{ $asset->brand ?? '-' }} {{ $asset->model_number ? '/ ' . $asset->model_number : '' }}</span>
            </li>
            <li class="py-2 border-bottom d-flex justify-content-between">
              <span class="text-muted">Serial No:</span>
              <span>{{ $asset->serial_number ?? '-' }}</span>
            </li>
            <li class="py-2 border-bottom d-flex justify-content-between">
              <span class="text-muted">Warranty Expiry:</span>
              <span>{{ optional($asset->warranty_expiry)->format('d M Y') ?? '-' }}</span>
            </li>
            <li class="py-2 border-bottom d-flex justify-content-between">
              <span class="text-muted">AMC Vendor:</span>
              <span>{{ $asset->amc_vendor_name ?? '-' }}</span>
            </li>
            <li class="py-2 d-flex justify-content-between">
              <span class="text-muted">AMC End Date:</span>
              <span>{{ optional($asset->amc_end_date)->format('d M Y') ?? '-' }}</span>
            </li>
          </ul>
          @if($asset->invoice_url)
            <a href="{{ $asset->invoice_url }}" target="_blank" class="btn btn-sm btn-outline-info w-100 mt-3">
              <i class="bi bi-file-earmark-text me-1"></i> View Invoice / AMC Document
            </a>
          @endif
        </div>
      </div>
    </div>

    {{-- Right: Checklists, PM Schedules, Work Orders --}}
    <div class="col-lg-8">
      {{-- Applicable Checklists + Web Inspection Form --}}
      <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center">
          <h6 class="fw-bold mb-0"><i class="bi bi-card-checklist me-1 text-primary"></i> Applicable Checklists</h6>
          <a href="{{ route($routePrefix . '.checklists.index') }}" class="btn btn-sm btn-outline-primary">Manage Templates</a>
        </div>
        <div class="card-body">
          @forelse($applicableChecklists as $chk)
            <div class="border rounded p-3 mb-2 d-flex justify-content-between align-items-center">
              <div>
                <div class="fw-bold">{{ $chk->title }} <span class="badge bg-secondary ms-1">{{ ucfirst($chk->frequency) }}</span></div>
                <small class="text-muted">{{ count($chk->items ?? []) }} checks • {{ $chk->requires_photo ? 'Photo Required' : 'Photo Optional' }}</small>
              </div>
              <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#inspectModal{{ $chk->id }}">
                <i class="bi bi-clipboard2-check me-1"></i> Log Inspection
              </button>
            </div>

            {{-- Inspection Modal --}}
            <div class="modal fade" id="inspectModal{{ $chk->id }}" tabindex="-1">
              <div class="modal-dialog modal-lg">
                <form method="POST" action="{{ route($routePrefix . '.checklists.submit', [$asset->id, $chk->id]) }}" enctype="multipart/form-data" class="modal-content">
                  @csrf
                  <input type="hidden" name="qr_scanned" value="1">
                  <div class="modal-header">
                    <h6 class="modal-title fw-bold">{{ $chk->title }} — {{ $asset->name }}</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                  </div>
                  <div class="modal-body">
                    @foreach(($chk->items ?? []) as $item)
                      <div class="mb-3">
                        <label class="form-label small fw-semibold">
                          {{ $item['label'] }}
                          @if(!empty($item['unit'])) <span class="text-muted">({{ $item['unit'] }})</span> @endif
                          @if(!empty($item['required'])) <span class="text-danger">*</span> @endif
                        </label>
                        @if(($item['type'] ?? 'text') === 'boolean')
                          <select name="responses[{{ $item['key'] }}]" class="form-select form-select-sm" {{ !empty($item['required']) ? 'required' : '' }}>
                            <option value="yes">Yes / OK</option>
                            <option value="no">No / Issue</option>
                          </select>
                        @elseif(($item['type'] ?? 'text') === 'number')
                          <input type="number" step="any" name="responses[{{ $item['key'] }}]" class="form-control form-control-sm" {{ !empty($item['required']) ? 'required' : '' }}>
                        @else
                          <input type="text" name="responses[{{ $item['key'] }}]" class="form-control form-control-sm" {{ !empty($item['required']) ? 'required' : '' }}>
                        @endif
                      </div>
                    @endforeach

                    <div class="row g-2 mb-3">
                      <div class="col-md-6">
                        <label class="form-label small fw-semibold">Overall Condition</label>
                        <select name="overall_status" class="form-select form-select-sm" required>
                          <option value="ok">OK (Normal)</option>
                          <option value="attention_needed">Attention Needed</option>
                          <option value="critical">Critical (Auto-create Work Order)</option>
                        </select>
                      </div>
                      <div class="col-md-6">
                        <label class="form-label small fw-semibold">Inspection Photo {{ $chk->requires_photo ? '*' : '(Optional)' }}</label>
                        <input type="file" name="photo" class="form-control form-control-sm" accept="image/*" {{ $chk->requires_photo ? 'required' : '' }}>
                      </div>
                    </div>

                    <div>
                      <label class="form-label small fw-semibold">Inspector Notes</label>
                      <textarea name="notes" rows="2" class="form-control form-control-sm"></textarea>
                    </div>
                  </div>
                  <div class="modal-footer">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success btn-sm">Submit Inspection</button>
                  </div>
                </form>
              </div>
            </div>
          @empty
            <p class="text-muted small mb-0">No checklist templates assigned to this asset or its category yet.</p>
          @endforelse
        </div>
      </div>

      {{-- Work Orders for Asset --}}
      <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center">
          <h6 class="fw-bold mb-0"><i class="bi bi-tools me-1 text-danger"></i> Work Order History</h6>
          <a href="{{ route($routePrefix . '.work-orders.index') }}" class="btn btn-sm btn-outline-danger">All Work Orders</a>
        </div>
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th class="ps-3">WO #</th>
                <th>Title</th>
                <th>Assigned</th>
                <th>Cost</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              @forelse($asset->workOrders->take(8) as $wo)
                <tr>
                  <td class="ps-3"><a href="{{ route($routePrefix . '.work-orders.show', $wo->id) }}" class="fw-bold">{{ $wo->wo_number }}</a></td>
                  <td>{{ $wo->title }}</td>
                  <td>{{ $wo->assignee?->name ?? ($wo->vendor_name ?? 'Unassigned') }}</td>
                  <td>₹{{ number_format((float)$wo->total_cost, 2) }}</td>
                  <td><span class="badge bg-primary-subtle text-primary">{{ ucfirst(str_replace('_', ' ', $wo->status)) }}</span></td>
                </tr>
              @empty
                <tr><td colspan="5" class="text-center text-muted py-3">No work orders for this asset.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>

      {{-- Recent Inspection Logs --}}
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white border-bottom">
          <h6 class="fw-bold mb-0"><i class="bi bi-clock-history me-1"></i> Recent Inspection Logs</h6>
        </div>
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th class="ps-3">Date</th>
                <th>Checklist</th>
                <th>Inspector</th>
                <th>Result</th>
                <th>Photo</th>
              </tr>
            </thead>
            <tbody>
              @forelse($asset->checklistLogs->take(8) as $log)
                <tr>
                  <td class="ps-3 small">{{ $log->inspected_at->format('d M Y, h:i A') }}</td>
                  <td>{{ $log->checklist?->title }}</td>
                  <td>{{ $log->inspector?->name ?? 'N/A' }}</td>
                  <td>
                    <span class="badge bg-{{ $log->overall_status === 'ok' ? 'success' : ($log->overall_status === 'critical' ? 'danger' : 'warning text-dark') }}">
                      {{ ucfirst(str_replace('_', ' ', $log->overall_status)) }}
                    </span>
                  </td>
                  <td>
                    @if($log->photo_url)
                      <a href="{{ $log->photo_url }}" target="_blank" class="btn btn-xs btn-outline-primary py-0 px-2">View</a>
                    @else
                      -
                    @endif
                  </td>
                </tr>
              @empty
                <tr><td colspan="5" class="text-center text-muted py-3">No inspections logged yet.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>
@endsection
