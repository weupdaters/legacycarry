@extends($layout)

@section('title', 'Inspection Logs')

@section('content')
<div class="container-fluid">
  @include('facility.partials.alerts-and-nav', [
    'pageTitle' => 'Asset Inspection Logs',
    'pageSubtitle' => 'Audit trail of daily/weekly QR scans, readings, and live inspection photos.',
  ])

  <div class="card border-0 shadow-sm mb-3">
    <div class="card-body p-3">
      <form method="GET" action="{{ route($routePrefix . '.checklists.logs') }}" class="row g-2">
        <div class="col-md-4">
          <select name="asset_id" class="form-select form-select-sm">
            <option value="">All Assets</option>
            @foreach($assets as $ast)
              <option value="{{ $ast->id }}" {{ request('asset_id') == $ast->id ? 'selected' : '' }}>{{ $ast->name }} ({{ $ast->asset_code }})</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-3">
          <select name="overall_status" class="form-select form-select-sm">
            <option value="">All Outcomes</option>
            <option value="ok" {{ request('overall_status') == 'ok' ? 'selected' : '' }}>OK</option>
            <option value="attention_needed" {{ request('overall_status') == 'attention_needed' ? 'selected' : '' }}>Attention Needed</option>
            <option value="critical" {{ request('overall_status') == 'critical' ? 'selected' : '' }}>Critical</option>
          </select>
        </div>
        <div class="col-md-2">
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
            <th class="ps-3">Inspected At</th>
            <th>Asset</th>
            <th>Checklist</th>
            <th>Inspector</th>
            <th>Readings</th>
            <th>QR / Proof</th>
            <th>Result</th>
          </tr>
        </thead>
        <tbody>
          @forelse($logs as $log)
            <tr>
              <td class="ps-3 small">{{ $log->inspected_at->format('d M Y, h:i A') }}</td>
              <td>
                <a href="{{ route($routePrefix . '.assets.show', $log->asset_id) }}" class="fw-bold">{{ $log->asset?->name ?? 'N/A' }}</a>
                <div class="small text-muted">{{ $log->asset?->building?->name ?? '' }}</div>
              </td>
              <td>{{ $log->checklist?->title ?? 'N/A' }}</td>
              <td>{{ $log->inspector?->name ?? 'N/A' }}</td>
              <td>
                @foreach(($log->responses ?? []) as $k => $val)
                  <span class="badge bg-light text-dark border me-1 mb-1">{{ str_replace('_', ' ', $k) }}: <strong>{{ is_array($val) ? json_encode($val) : $val }}</strong></span>
                @endforeach
                @if($log->notes)
                  <div class="small text-muted mt-1">{{ $log->notes }}</div>
                @endif
              </td>
              <td>
                @if($log->qr_scanned)
                  <span class="badge bg-success-subtle text-success">QR Verified</span>
                @endif
                @if($log->photo_url)
                  <a href="{{ $log->photo_url }}" target="_blank" class="btn btn-xs btn-outline-primary py-0 px-2 mt-1">Photo</a>
                @endif
              </td>
              <td>
                <span class="badge bg-{{ $log->overall_status === 'ok' ? 'success' : ($log->overall_status === 'critical' ? 'danger' : 'warning text-dark') }}">
                  {{ ucfirst(str_replace('_', ' ', $log->overall_status)) }}
                </span>
              </td>
            </tr>
          @empty
            <tr><td colspan="7" class="text-center py-5 text-muted">No inspection logs found.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
    @if($logs->hasPages())
      <div class="card-footer bg-white">{{ $logs->links() }}</div>
    @endif
  </div>
</div>
@endsection
