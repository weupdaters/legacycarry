@extends($layout)

@section('title', 'Asset Inventory & QR Codes')

@section('content')
<div class="container-fluid">
  @include('facility.partials.alerts-and-nav', [
    'pageTitle' => 'Asset Inventory & QR Tags',
    'pageSubtitle' => 'Track lifts, DG sets, water pumps, fire systems, and generate printable QR stickers.',
  ])

  <div class="card border-0 shadow-sm mb-3">
    <div class="card-body p-3">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex gap-2">
          <a href="{{ route($routePrefix . '.assets.create', $societyId ? ['society_id' => $societyId] : []) }}" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-lg me-1"></i> Register New Asset
          </a>
          <a href="{{ route($routePrefix . '.assets.print-qr', array_filter(['society_id' => $societyId, 'building_id' => request('building_id')])) }}"
             target="_blank" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-printer me-1"></i> Print All QR Stickers (A4)
          </a>
        </div>
      </div>

      <form method="GET" action="{{ route($routePrefix . '.assets.index') }}" class="row g-2">
        @if($societyId && $isSuperAdmin)
          <input type="hidden" name="society_id" value="{{ $societyId }}">
        @endif
        <div class="col-md-3">
          <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Search name, code, serial...">
        </div>
        <div class="col-md-3">
          <select name="building_id" class="form-select form-select-sm">
            <option value="">All Buildings</option>
            @foreach($buildings as $bld)
              <option value="{{ $bld->id }}" {{ request('building_id') == $bld->id ? 'selected' : '' }}>{{ $bld->name }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-2">
          <select name="category" class="form-select form-select-sm">
            <option value="">All Categories</option>
            @foreach($categories as $k => $v)
              <option value="{{ $k }}" {{ request('category') == $k ? 'selected' : '' }}>{{ $v }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-2">
          <select name="status" class="form-select form-select-sm">
            <option value="">All Statuses</option>
            @foreach($statuses as $k => $v)
              <option value="{{ $k }}" {{ request('status') == $k ? 'selected' : '' }}>{{ $v }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-2">
          <button type="submit" class="btn btn-secondary btn-sm w-100"><i class="bi bi-funnel me-1"></i> Filter</button>
        </div>
      </form>
    </div>
  </div>

  <div class="card border-0 shadow-sm">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th class="ps-3">QR</th>
            <th>Asset Code & Name</th>
            <th>Category</th>
            <th>Building / Location</th>
            <th>AMC / Warranty</th>
            <th>Status</th>
            <th class="text-end pe-3">Actions</th>
          </tr>
        </thead>
        <tbody>
          @forelse($assets as $asset)
            <tr>
              <td class="ps-3">
                <a href="{{ route($routePrefix . '.assets.show', $asset->id) }}" title="View QR & Profile">
                  <img src="{{ $qrDataUris[$asset->id] }}" alt="QR" width="48" height="48" class="border rounded p-1 bg-white">
                </a>
              </td>
              <td>
                <a href="{{ route($routePrefix . '.assets.show', $asset->id) }}" class="fw-bold text-primary text-decoration-none">
                  {{ $asset->name }}
                </a>
                <div class="small text-muted">{{ $asset->asset_code }} @if($asset->brand) • {{ $asset->brand }} @endif</div>
              </td>
              <td><span class="badge bg-info-subtle text-info">{{ $categories[$asset->category] ?? $asset->category }}</span></td>
              <td>
                <div class="small fw-semibold">{{ $asset->building?->name ?? 'General' }}</div>
                <small class="text-muted">{{ $asset->location?->name ?? '-' }}</small>
              </td>
              <td>
                @if($asset->amc_end_date)
                  <div class="small">AMC: {{ $asset->amc_end_date->format('d M Y') }}</div>
                @endif
                @if($asset->warranty_expiry)
                  <small class="text-muted">War: {{ $asset->warranty_expiry->format('d M Y') }}</small>
                @endif
                @if(!$asset->amc_end_date && !$asset->warranty_expiry)
                  <span class="text-muted small">-</span>
                @endif
              </td>
              <td>
                @php
                  $badge = match($asset->status) {
                    'active' => 'success',
                    'under_maintenance' => 'warning text-dark',
                    'out_of_service' => 'danger',
                    default => 'secondary',
                  };
                @endphp
                <span class="badge bg-{{ $badge }}">{{ $statuses[$asset->status] ?? $asset->status }}</span>
              </td>
              <td class="text-end pe-3">
                <a href="{{ route($routePrefix . '.assets.qr-download', $asset->id) }}" class="btn btn-sm btn-outline-dark" title="Download QR SVG">
                  <i class="bi bi-qr-code"></i>
                </a>
                <a href="{{ route($routePrefix . '.assets.show', $asset->id) }}" class="btn btn-sm btn-outline-primary" title="View Details">
                  <i class="bi bi-eye"></i>
                </a>
                <a href="{{ route($routePrefix . '.assets.edit', $asset->id) }}" class="btn btn-sm btn-outline-secondary" title="Edit">
                  <i class="bi bi-pencil"></i>
                </a>
                <form method="POST" action="{{ route($routePrefix . '.assets.destroy', $asset->id) }}" class="d-inline" onsubmit="return confirm('Delete this asset?');">
                  @csrf @method('DELETE')
                  <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                </form>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="7" class="text-center py-5 text-muted">No assets registered yet. Click "Register New Asset" to create your first QR-tagged asset.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
    @if($assets->hasPages())
      <div class="card-footer bg-white">{{ $assets->links() }}</div>
    @endif
  </div>
</div>
@endsection
