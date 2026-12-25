@extends($layout)

@section('title', 'Work Orders')

@section('content')
<div class="container-fluid">
  @include('facility.partials.alerts-and-nav', [
    'pageTitle' => 'Work Order Management',
    'pageSubtitle' => 'Track breakdown repairs, staff assignments, spare parts, and closure verification.',
  ])

  <div class="card border-0 shadow-sm mb-3">
    <div class="card-body p-3">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createWoModal">
          <i class="bi bi-plus-lg me-1"></i> Create Work Order
        </button>
      </div>

      <form method="GET" action="{{ route($routePrefix . '.work-orders.index') }}" class="row g-2">
        @if($societyId && $isSuperAdmin)
          <input type="hidden" name="society_id" value="{{ $societyId }}">
        @endif
        <div class="col-md-3">
          <select name="status" class="form-select form-select-sm">
            <option value="">All Statuses</option>
            @foreach(['open', 'assigned', 'in_progress', 'pending_verification', 'completed', 'cancelled'] as $st)
              <option value="{{ $st }}" {{ request('status') == $st ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $st)) }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-3">
          <select name="priority" class="form-select form-select-sm">
            <option value="">All Priorities</option>
            @foreach(['urgent', 'high', 'medium', 'low'] as $p)
              <option value="{{ $p }}" {{ request('priority') == $p ? 'selected' : '' }}>{{ ucfirst($p) }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-3">
          <select name="work_type" class="form-select form-select-sm">
            <option value="">All Types</option>
            @foreach($workTypes as $k => $v)
              <option value="{{ $k }}" {{ request('work_type') == $k ? 'selected' : '' }}>{{ $v }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-3">
          <button type="submit" class="btn btn-secondary btn-sm w-100">Filter</button>
        </div>
      </form>
    </div>
  </div>

  <div class="card border-0 shadow-sm">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th class="ps-3">WO #</th>
            <th>Title & Source</th>
            <th>Asset / Building</th>
            <th>Assigned To</th>
            <th>Priority</th>
            <th>Cost (₹)</th>
            <th>Status</th>
            <th class="text-end pe-3">Action</th>
          </tr>
        </thead>
        <tbody>
          @forelse($workOrders as $wo)
            <tr>
              <td class="ps-3">
                <a href="{{ route($routePrefix . '.work-orders.show', $wo->id) }}" class="fw-bold text-primary">{{ $wo->wo_number }}</a>
                <div class="small text-muted">{{ $wo->created_at->format('d M Y') }}</div>
              </td>
              <td>
                <div class="fw-semibold">{{ $wo->title }}</div>
                <small class="text-muted">{{ $workTypes[$wo->work_type] ?? $wo->work_type }}</small>
                @if($wo->ticket)
                  <span class="badge bg-info-subtle text-info ms-1">Ticket #{{ $wo->ticket->ticket_number }}</span>
                @endif
              </td>
              <td>
                <div class="small fw-semibold">{{ $wo->asset?->name ?? ($wo->building?->name ?? 'General') }}</div>
                <small class="text-muted">{{ $wo->location?->name ?? '' }}</small>
              </td>
              <td>
                <div>{{ $wo->assignee?->name ?? ($wo->vendor_name ?? 'Unassigned') }}</div>
                @if($wo->vendor_phone) <small class="text-muted">{{ $wo->vendor_phone }}</small> @endif
              </td>
              <td>
                <span class="badge bg-{{ $wo->priority === 'urgent' ? 'danger' : ($wo->priority === 'high' ? 'warning text-dark' : 'secondary') }}">
                  {{ ucfirst($wo->priority) }}
                </span>
              </td>
              <td>₹{{ number_format((float)$wo->total_cost, 2) }}</td>
              <td>
                @php
                  $woBadge = match($wo->status) {
                    'completed' => 'success',
                    'pending_verification' => 'info text-dark',
                    'in_progress' => 'primary',
                    'assigned' => 'warning text-dark',
                    'cancelled' => 'secondary',
                    default => 'danger',
                  };
                @endphp
                <span class="badge bg-{{ $woBadge }}">{{ ucfirst(str_replace('_', ' ', $wo->status)) }}</span>
              </td>
              <td class="text-end pe-3">
                <a href="{{ route($routePrefix . '.work-orders.show', $wo->id) }}" class="btn btn-sm btn-outline-primary">Manage</a>
              </td>
            </tr>
          @empty
            <tr><td colspan="8" class="text-center py-5 text-muted">No work orders found.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
    @if($workOrders->hasPages())
      <div class="card-footer bg-white">{{ $workOrders->links() }}</div>
    @endif
  </div>
</div>

{{-- Create Work Order Modal --}}
<div class="modal fade" id="createWoModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST" action="{{ route($routePrefix . '.work-orders.store') }}" enctype="multipart/form-data" class="modal-content">
      @csrf
      <div class="modal-header">
        <h6 class="modal-title fw-bold">Create New Work Order</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          @if($isSuperAdmin)
            <div class="col-md-12">
              <label class="form-label small fw-semibold">Society <span class="text-danger">*</span></label>
              <select name="society_id" id="woSocietySelect" class="form-select form-select-sm" required>
                <option value="">-- Select Society --</option>
                @foreach($societies as $soc)
                  <option value="{{ $soc->id }}" {{ (int)($societyId ?? 0) === (int)$soc->id ? 'selected' : '' }}>{{ $soc->name }}</option>
                @endforeach
              </select>
            </div>
          @endif
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Building / Tower (Optional)</label>
            <select name="building_id" id="woBuildingSelect" class="form-select form-select-sm">
              <option value="">-- All / Select Building --</option>
              @foreach($buildings as $bld)
                <option value="{{ $bld->id }}" data-society="{{ $bld->society_id }}">{{ $bld->name }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Asset (Optional)</label>
            <select name="asset_id" id="woAssetSelect" class="form-select form-select-sm">
              <option value="">-- General / No Specific Asset --</option>
              @foreach($assets as $ast)
                <option value="{{ $ast->id }}" data-society="{{ $ast->society_id }}" data-building="{{ $ast->building_id }}">{{ $ast->name }} ({{ $ast->asset_code }})</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Work Type</label>
            <select name="work_type" class="form-select form-select-sm" required>
              @foreach($workTypes as $k => $v)
                <option value="{{ $k }}">{{ $v }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-8">
            <label class="form-label small fw-semibold">Issue / Work Title <span class="text-danger">*</span></label>
            <input type="text" name="title" class="form-control form-control-sm" placeholder="e.g. Lift #2 door sensor malfunction" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Priority</label>
            <select name="priority" class="form-select form-select-sm" required>
              <option value="medium">Medium</option>
              <option value="high">High</option>
              <option value="urgent">Urgent</option>
              <option value="low">Low</option>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold">Description</label>
            <textarea name="description" rows="2" class="form-control form-control-sm"></textarea>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Assign Staff</label>
            <select name="assigned_to" id="woStaffSelect" class="form-select form-select-sm">
              <option value="">-- Unassigned --</option>
              @foreach($staffUsers as $staff)
                <option value="{{ $staff->id }}" data-society="{{ $staff->user_society_id }}" data-role="{{ $staff->role }}">{{ $staff->name }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">External Vendor Name</label>
            <input type="text" name="vendor_name" class="form-control form-control-sm" placeholder="Optional">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Vendor Phone</label>
            <input type="text" name="vendor_phone" class="form-control form-control-sm" placeholder="Optional">
          </div>
          <div class="col-md-6 d-flex align-items-center">
            <div class="form-check form-switch mt-2">
              <input class="form-check-input" type="checkbox" name="is_payable" value="1" id="woPayableSwitch">
              <label class="form-check-label small fw-semibold" for="woPayableSwitch">
                Payable to Staff Wallet on Approval (Optional)
              </label>
            </div>
          </div>
          <div class="col-md-6" id="woPayoutWrap" style="display:none;">
            <label class="form-label small fw-semibold">Approved Payout Amount (₹)</label>
            <input type="number" step="0.01" min="0" name="payout_amount" class="form-control form-control-sm" placeholder="e.g. 500.00">
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold">Before Photo (Optional)</label>
            <input type="file" name="before_photo" class="form-control form-control-sm" accept="image/*">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary btn-sm">Create Work Order</button>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
  const socSel = document.getElementById('woSocietySelect');
  const bldSel = document.getElementById('woBuildingSelect');
  const astSel = document.getElementById('woAssetSelect');
  const stfSel = document.getElementById('woStaffSelect');
  const paySw  = document.getElementById('woPayableSwitch');
  const payBox = document.getElementById('woPayoutWrap');

  function filterOptions() {
    const soc = socSel ? socSel.value : '';

    if (bldSel) {
      [...bldSel.options].forEach(opt => {
        if (!opt.value) return;
        opt.hidden = soc !== '' && opt.dataset.society !== soc;
      });
      if (bldSel.selectedOptions[0]?.hidden) bldSel.value = '';
    }

    if (astSel) {
      const curBld = bldSel ? bldSel.value : '';
      [...astSel.options].forEach(opt => {
        if (!opt.value) return;
        const matchSoc = soc === '' || opt.dataset.society === soc;
        const matchBld = curBld === '' || opt.dataset.building === curBld;
        opt.hidden = !(matchSoc && matchBld);
      });
      if (astSel.selectedOptions[0]?.hidden) astSel.value = '';
    }

    if (stfSel) {
      [...stfSel.options].forEach(opt => {
        if (!opt.value) return;
        if (soc === '' || opt.dataset.role === 'super_admin') {
          opt.hidden = false;
        } else {
          opt.hidden = opt.dataset.society !== soc;
        }
      });
      if (stfSel.selectedOptions[0]?.hidden) stfSel.value = '';
    }
  }

  socSel?.addEventListener('change', filterOptions);
  bldSel?.addEventListener('change', filterOptions);
  filterOptions();

  paySw?.addEventListener('change', function() {
    if (payBox) payBox.style.display = this.checked ? 'block' : 'none';
  });
});
</script>
@endsection
