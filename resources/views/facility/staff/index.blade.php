@extends($layout)

@section('title', 'Assign Facility Staff')

@section('content')
<div class="container-fluid">
  @include('facility.partials.alerts-and-nav', [
    'pageTitle' => 'Assign Facility Staff & Roles',
    'pageSubtitle' => 'Search by phone number to link existing users or create new staff/managers for your society.',
  ])

  <div class="row g-3">
    <div class="col-lg-5">
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white border-bottom">
          <h6 class="fw-bold mb-0"><i class="bi bi-person-plus me-1 text-primary"></i> Find by Phone / Add Staff</h6>
        </div>
        <div class="card-body">
          <form method="POST" action="{{ route($routePrefix . '.staff.store') }}">
            @csrf
            @if($isSuperAdmin)
              <div class="mb-2">
                <label class="form-label small fw-semibold">Society <span class="text-danger">*</span></label>
                <select name="society_id" class="form-select form-select-sm" required>
                  <option value="">-- Select Society --</option>
                  @foreach($societies as $soc)
                    <option value="{{ $soc->id }}" {{ (int)($societyId ?? 0) === (int)$soc->id ? 'selected' : '' }}>{{ $soc->name }}</option>
                  @endforeach
                </select>
              </div>
            @endif

            <div class="mb-2">
              <label class="form-label small fw-semibold">Phone Number <span class="text-danger">*</span></label>
              <div class="input-group input-group-sm">
                <input type="text" name="phone" id="staffPhoneInput" class="form-control" placeholder="10-digit mobile number" required>
                <button type="button" class="btn btn-outline-primary" id="lookupPhoneBtn">Search</button>
              </div>
              <small id="lookupStatus" class="text-muted"></small>
            </div>

            <div class="mb-2">
              <label class="form-label small fw-semibold">Full Name</label>
              <input type="text" name="name" id="staffNameInput" class="form-control form-control-sm" placeholder="Required if new user">
            </div>

            <div class="row g-2 mb-2">
              <div class="col-6">
                <label class="form-label small fw-semibold">Account Role <span class="text-danger">*</span></label>
                <select name="role" id="staffRoleSelect" class="form-select form-select-sm" required>
                  <option value="labor">Technician / Staff (labor)</option>
                  <option value="employee">Service Employee</option>
                  <option value="guard">Security Guard</option>
                  <option value="resident">Resident / Manager</option>
                </select>
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold">1-Click Permission Preset</label>
                <select name="preset_role" id="presetRoleSelect" class="form-select form-select-sm">
                  <option value="">-- Keep Existing --</option>
                  @foreach($presetRoles as $key => $preset)
                    <option value="{{ $key }}">{{ $preset['label'] }}</option>
                  @endforeach
                </select>
              </div>
            </div>

            <button type="submit" class="btn btn-primary btn-sm w-100 mt-2">Assign / Create Staff</button>
          </form>
        </div>
      </div>
    </div>

    <div class="col-lg-7">
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white border-bottom">
          <h6 class="fw-bold mb-0">Assigned Society Staff & Roles</h6>
        </div>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Name</th>
                <th>Phone</th>
                <th>Role</th>
                @if($isSuperAdmin)
                  <th class="text-end">Permissions</th>
                @endif
              </tr>
            </thead>
            <tbody>
              @forelse($staffUsers as $staff)
                <tr>
                  <td class="fw-semibold">{{ $staff->name }}</td>
                  <td>{{ $staff->phone }}</td>
                  <td><span class="badge bg-info text-dark text-uppercase">{{ $staff->role }}</span></td>
                  @if($isSuperAdmin)
                    <td class="text-end">
                      <a href="{{ route('admin.permissions.edit', $staff->id) }}" class="btn btn-outline-primary btn-sm">Manage Permission</a>
                    </td>
                  @endif
                </tr>
              @empty
                <tr><td colspan="4" class="text-center text-muted py-4">No staff assigned to this society yet.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
document.getElementById('lookupPhoneBtn')?.addEventListener('click', async function() {
  const phone = document.getElementById('staffPhoneInput').value.trim();
  const statusEl = document.getElementById('lookupStatus');
  if (phone.length < 6) {
    statusEl.textContent = 'Enter at least 6 digits to search.';
    return;
  }
  statusEl.textContent = 'Searching...';
  try {
    const res = await fetch(`{{ route($routePrefix . '.staff.lookup') }}?phone=${encodeURIComponent(phone)}`);
    const data = await res.json();
    if (data.found && data.user) {
      document.getElementById('staffNameInput').value = data.user.name || '';
      if (data.user.role) {
        const opt = document.querySelector(`#staffRoleSelect option[value="${data.user.role}"]`);
        if (opt) document.getElementById('staffRoleSelect').value = data.user.role;
      }
      statusEl.textContent = `Found existing user: ${data.user.name} (${data.user.role})`;
      statusEl.className = 'text-success small';
    } else {
      statusEl.textContent = 'No existing account found — fill Name above to create a new account.';
      statusEl.className = 'text-warning small';
    }
  } catch (e) {
    statusEl.textContent = 'Lookup failed.';
  }
});
</script>
@endsection
