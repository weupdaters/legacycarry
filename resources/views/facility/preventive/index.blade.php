@extends($layout)

@section('title', 'Scheduled Service & AMC')

@section('content')
<div class="container-fluid">
  @include('facility.partials.alerts-and-nav', [
    'pageTitle' => 'Scheduled Service & AMC Scheduler',
    'pageSubtitle' => 'Automated service calendar, due reminders, and AMC vendor tracking.',
  ])

  <div class="row g-3">
    <div class="col-lg-4">
      <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white border-bottom">
          <h6 class="fw-bold mb-0"><i class="bi bi-calendar-plus me-1 text-primary"></i> Create Scheduled Service / AMC</h6>
        </div>
        <div class="card-body">
          <form method="POST" action="{{ route($routePrefix . '.pm.store') }}">
            @csrf
            @if($isSuperAdmin)
              <div class="mb-2">
                <label class="form-label small fw-semibold">Society</label>
                <select id="pmSocietySelect" class="form-select form-select-sm">
                  <option value="">-- All Societies --</option>
                  @foreach($societies as $soc)
                    <option value="{{ $soc->id }}" {{ (int)($societyId ?? 0) === (int)$soc->id ? 'selected' : '' }}>{{ $soc->name }}</option>
                  @endforeach
                </select>
              </div>
            @endif
            <div class="mb-2">
              <label class="form-label small fw-semibold">Building / Tower</label>
              <select id="pmBuildingSelect" class="form-select form-select-sm">
                <option value="">-- All Buildings --</option>
                @foreach($buildings ?? [] as $bld)
                  <option value="{{ $bld->id }}" data-society="{{ $bld->society_id }}">{{ $bld->name }}</option>
                @endforeach
              </select>
            </div>
            <div class="mb-2">
              <label class="form-label small fw-semibold">Asset <span class="text-danger">*</span></label>
              <select name="asset_id" id="pmAssetSelect" class="form-select form-select-sm" required>
                <option value="">-- Select Asset --</option>
                @foreach($assets as $ast)
                  <option value="{{ $ast->id }}" data-society="{{ $ast->society_id }}" data-building="{{ $ast->building_id }}">{{ $ast->name }} ({{ $ast->asset_code }})</option>
                @endforeach
              </select>
            </div>
            <div class="mb-2">
              <label class="form-label small fw-semibold">Task Title <span class="text-danger">*</span></label>
              <input type="text" name="title" class="form-control form-control-sm" placeholder="e.g. Monthly Lift Safety & Rope Lubrication" required>
            </div>
            <div class="row g-2 mb-2">
              <div class="col-6">
                <label class="form-label small fw-semibold">Type</label>
                <select name="maintenance_type" class="form-select form-select-sm" required>
                  @foreach($maintenanceTypes as $k => $v)
                    <option value="{{ $k }}">{{ $v }}</option>
                  @endforeach
                </select>
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold">Repeat Every (Days)</label>
                <input type="number" name="frequency_days" class="form-control form-control-sm" value="30" min="1" required>
              </div>
            </div>
            <div class="row g-2 mb-2">
              <div class="col-6">
                <label class="form-label small fw-semibold">Next Due Date <span class="text-danger">*</span></label>
                <input type="date" name="next_due_date" class="form-control form-control-sm" value="{{ now()->addDays(30)->format('Y-m-d') }}" required>
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold">Alert Days Before</label>
                <input type="number" name="reminder_days_before" class="form-control form-control-sm" value="7" min="0" max="90">
              </div>
            </div>
            <div class="row g-2 mb-2">
              <div class="col-6">
                <label class="form-label small fw-semibold">Vendor Name</label>
                <input type="text" name="vendor_name" class="form-control form-control-sm">
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold">Vendor Phone</label>
                <input type="text" name="vendor_phone" class="form-control form-control-sm">
              </div>
            </div>
            <div class="row g-2 mb-3">
              <div class="col-6">
                <label class="form-label small fw-semibold">Assign Staff</label>
                <select name="assigned_to" class="form-select form-select-sm">
                  <option value="">-- Optional --</option>
                  @foreach($staffUsers as $staff)
                    <option value="{{ $staff->id }}">{{ $staff->name }}</option>
                  @endforeach
                </select>
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold">Estimated Cost (₹)</label>
                <input type="number" step="0.01" name="estimated_cost" class="form-control form-control-sm">
              </div>
            </div>
            <button type="submit" class="btn btn-primary btn-sm w-100">Create Scheduled Service</button>
          </form>
        </div>
      </div>

      <script>
      document.addEventListener('DOMContentLoaded', function() {
        const socSel = document.getElementById('pmSocietySelect');
        const bldSel = document.getElementById('pmBuildingSelect');
        const astSel = document.getElementById('pmAssetSelect');
        function filterPm() {
          const soc = socSel ? socSel.value : '';
          if (bldSel) {
            [...bldSel.options].forEach(o => { if (o.value) o.hidden = soc !== '' && o.dataset.society !== soc; });
            if (bldSel.selectedOptions[0]?.hidden) bldSel.value = '';
          }
          const bld = bldSel ? bldSel.value : '';
          if (astSel) {
            [...astSel.options].forEach(o => {
              if (!o.value) return;
              o.hidden = !((soc === '' || o.dataset.society === soc) && (bld === '' || o.dataset.building === bld));
            });
            if (astSel.selectedOptions[0]?.hidden) astSel.value = '';
          }
        }
        socSel?.addEventListener('change', filterPm);
        bldSel?.addEventListener('change', filterPm);
        filterPm();
      });
      </script>

      <div class="card border-0 shadow-sm">
        <div class="card-body">
          <h6 class="fw-bold small mb-2">Manual Reminder Dispatch</h6>
          <p class="text-muted small mb-2">Automatic reminders run daily at 08:00 AM. You can also send due/overdue alerts immediately:</p>
          <form method="POST" action="{{ route($routePrefix . '.pm.send-reminders') }}">
            @csrf
            <button type="submit" class="btn btn-outline-warning btn-sm w-100 text-dark">
              <i class="bi bi-bell-fill me-1"></i> Send Due Reminders Now
            </button>
          </form>
        </div>
      </div>
    </div>

    <div class="col-lg-8">
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
          <h6 class="fw-bold mb-0">Maintenance Calendar & Schedules</h6>
          <form method="GET" action="{{ route($routePrefix . '.pm.index') }}" class="d-flex gap-2">
            <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
              <option value="">All Statuses</option>
              <option value="overdue" {{ request('status') == 'overdue' ? 'selected' : '' }}>Overdue</option>
              <option value="due_soon" {{ request('status') == 'due_soon' ? 'selected' : '' }}>Due Soon</option>
              <option value="scheduled" {{ request('status') == 'scheduled' ? 'selected' : '' }}>Scheduled</option>
            </select>
          </form>
        </div>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th class="ps-3">Asset & Task</th>
                <th>Frequency</th>
                <th>Next Due</th>
                <th>Vendor / Staff</th>
                <th>Status</th>
                <th class="text-end pe-3">Action</th>
              </tr>
            </thead>
            <tbody>
              @forelse($schedules as $pm)
                <tr>
                  <td class="ps-3">
                    <div class="fw-bold">{{ $pm->title }}</div>
                    <small class="text-muted">{{ $pm->asset?->name }} ({{ $pm->asset?->asset_code }})</small>
                  </td>
                  <td>Every {{ $pm->frequency_days }} days</td>
                  <td>
                    <div class="fw-semibold">{{ optional($pm->next_due_date)->format('d M Y') }}</div>
                    @if($pm->last_service_date)
                      <small class="text-muted">Last: {{ $pm->last_service_date->format('d M Y') }}</small>
                    @endif
                  </td>
                  <td>
                    <div class="small">{{ $pm->vendor_name ?: ($pm->assignee?->name ?? 'Unassigned') }}</div>
                    @if($pm->vendor_phone) <small class="text-muted">{{ $pm->vendor_phone }}</small> @endif
                  </td>
                  <td>
                    @if($pm->status === 'overdue')
                      <span class="badge bg-danger">Overdue</span>
                    @elseif($pm->status === 'due_soon')
                      <span class="badge bg-warning text-dark">Due Soon</span>
                    @else
                      <span class="badge bg-success-subtle text-success">Scheduled</span>
                    @endif
                  </td>
                  <td class="text-end pe-3">
                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editPmModal{{ $pm->id }}" title="Edit Schedule">
                      <i class="bi bi-pencil"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#completePmModal{{ $pm->id }}">
                      Mark Done
                    </button>
                    <form method="POST" action="{{ route($routePrefix . '.pm.destroy', $pm->id) }}" class="d-inline" onsubmit="return confirm('Delete schedule?');">
                      @csrf @method('DELETE')
                      <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                    </form>
                  </td>
                </tr>
              @empty
                <tr><td colspan="6" class="text-center py-5 text-muted">No preventive maintenance schedules created yet.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
        @if($schedules->hasPages())
          <div class="card-footer bg-white">{{ $schedules->links() }}</div>
        @endif
      </div>
    </div>
  </div>

  @foreach($schedules as $pm)
    {{-- Edit PM Modal --}}
    <div class="modal fade" id="editPmModal{{ $pm->id }}" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content bg-white">
          <form method="POST" action="{{ route($routePrefix . '.pm.update', $pm->id) }}">
            @csrf @method('PUT')
            <div class="modal-header">
              <h6 class="modal-title fw-bold">Edit PM Schedule: {{ $pm->title }}</h6>
              <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
              <div class="mb-2">
                <label class="form-label small fw-semibold">Asset</label>
                <select name="asset_id" class="form-select form-select-sm" required>
                  @foreach($assets as $ast)
                    <option value="{{ $ast->id }}" {{ $pm->asset_id == $ast->id ? 'selected' : '' }}>{{ $ast->name }}</option>
                  @endforeach
                </select>
              </div>
              <div class="mb-2">
                <label class="form-label small fw-semibold">Task Title</label>
                <input type="text" name="title" class="form-control form-control-sm" value="{{ $pm->title }}" required>
              </div>
              <div class="row g-2 mb-2">
                <div class="col-6">
                  <label class="form-label small fw-semibold">Type</label>
                  <select name="maintenance_type" class="form-select form-select-sm" required>
                    @foreach($maintenanceTypes as $k => $v)
                      <option value="{{ $k }}" {{ $pm->maintenance_type == $k ? 'selected' : '' }}>{{ $v }}</option>
                    @endforeach
                  </select>
                </div>
                <div class="col-6">
                  <label class="form-label small fw-semibold">Frequency (Days)</label>
                  <input type="number" name="frequency_days" class="form-control form-control-sm" value="{{ $pm->frequency_days }}" min="1" required>
                </div>
              </div>
              <div class="row g-2 mb-2">
                <div class="col-6">
                  <label class="form-label small fw-semibold">Next Due Date</label>
                  <input type="date" name="next_due_date" class="form-control form-control-sm" value="{{ optional($pm->next_due_date)->format('Y-m-d') }}" required>
                </div>
                <div class="col-6">
                  <label class="form-label small fw-semibold">Alert Days Before</label>
                  <input type="number" name="reminder_days_before" class="form-control form-control-sm" value="{{ $pm->reminder_days_before }}">
                </div>
              </div>
              <div class="row g-2 mb-2">
                <div class="col-6">
                  <label class="form-label small fw-semibold">Vendor Name</label>
                  <input type="text" name="vendor_name" class="form-control form-control-sm" value="{{ $pm->vendor_name }}">
                </div>
                <div class="col-6">
                  <label class="form-label small fw-semibold">Vendor Phone</label>
                  <input type="text" name="vendor_phone" class="form-control form-control-sm" value="{{ $pm->vendor_phone }}">
                </div>
              </div>
              <div class="row g-2">
                <div class="col-6">
                  <label class="form-label small fw-semibold">Assign Staff</label>
                  <select name="assigned_to" class="form-select form-select-sm">
                    <option value="">-- Optional --</option>
                    @foreach($staffUsers as $staff)
                      <option value="{{ $staff->id }}" {{ $pm->assigned_to == $staff->id ? 'selected' : '' }}>{{ $staff->name }}</option>
                    @endforeach
                  </select>
                </div>
                <div class="col-6">
                  <label class="form-label small fw-semibold">Estimated Cost (₹)</label>
                  <input type="number" step="0.01" name="estimated_cost" class="form-control form-control-sm" value="{{ $pm->estimated_cost }}">
                </div>
              </div>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
              <button type="submit" class="btn btn-primary btn-sm">Update Schedule</button>
            </div>
          </form>
        </div>
      </div>
    </div>

    <div class="modal fade" id="completePmModal{{ $pm->id }}" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content bg-white">
          <form method="POST" action="{{ route($routePrefix . '.pm.complete', $pm->id) }}">
            @csrf
            <div class="modal-header">
              <h6 class="modal-title fw-bold">Complete Service: {{ $pm->title }}</h6>
              <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
              <div class="mb-3">
                <label class="form-label small fw-semibold">Service Date</label>
                <input type="date" name="service_date" class="form-control" value="{{ now()->format('Y-m-d') }}" required>
              </div>
              <div class="mb-3">
                <label class="form-label small fw-semibold">Actual Cost (₹)</label>
                <input type="number" step="0.01" name="actual_cost" class="form-control" value="{{ $pm->estimated_cost }}">
              </div>
              <div class="mb-3">
                <label class="form-label small fw-semibold">Service Notes</label>
                <textarea name="notes" rows="2" class="form-control" placeholder="Work done, oil/filter changed, vendor engineer name..."></textarea>
              </div>
              <div class="form-check">
                <input type="checkbox" name="log_work_order" value="1" class="form-check-input" id="logWo{{ $pm->id }}" checked>
                <label class="form-check-label small" for="logWo{{ $pm->id }}">Record completed Work Order for expense ledger</label>
              </div>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
              <button type="submit" class="btn btn-success btn-sm">Complete & Advance Next Due Date</button>
            </div>
          </form>
        </div>
      </div>
    </div>
  @endforeach
</div>
@endsection
