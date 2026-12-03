<div class="py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
  <div>
    <h4 class="fw-semibold mb-1">
      <i class="bi bi-building-gear me-1 text-primary"></i> {{ $pageTitle ?? 'Facility & Asset Management' }}
    </h4>
    <p class="text-muted small mb-0">{{ $pageSubtitle ?? 'Manage buildings, QR-tagged assets, inspection checklists, AMC schedules, and work orders.' }}</p>
  </div>
  <div class="d-flex flex-wrap align-items-center gap-2">
    @if(!empty($isSuperAdmin) && isset($societies) && $societies->count() > 0 && empty($hideSocietyFilter))
      <form method="GET" action="{{ url()->current() }}" class="d-flex align-items-center gap-1">
        <select name="society_id" class="form-select form-select-sm" onchange="this.form.submit()" style="min-width: 190px;">
          <option value="">All Societies</option>
          @foreach($societies as $soc)
            <option value="{{ $soc->id }}" {{ (int)($societyId ?? 0) === (int)$soc->id ? 'selected' : '' }}>
              {{ $soc->name }}
            </option>
          @endforeach
        </select>
      </form>
    @endif
    @isset($headerActions)
      {{ $headerActions }}
    @endisset
  </div>
</div>

{{-- Sub-navigation pills --}}
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body py-2 px-3">
    <ul class="nav nav-pills flex-wrap gap-1">
      <li class="nav-item">
        <a class="nav-link py-1 px-3 {{ Request::routeIs($routePrefix . '.dashboard') ? 'active' : 'text-dark' }}"
           href="{{ route($routePrefix . '.dashboard', $societyId ? ['society_id' => $societyId] : []) }}">
          <i class="bi bi-speedometer2 me-1"></i> Overview & Reports
        </a>
      </li>
      <li class="nav-item">
        <a class="nav-link py-1 px-3 {{ Request::routeIs($routePrefix . '.buildings.*') ? 'active' : 'text-dark' }}"
           href="{{ route($routePrefix . '.buildings.index', $societyId ? ['society_id' => $societyId] : []) }}">
          <i class="bi bi-buildings me-1"></i> Buildings & Areas
        </a>
      </li>
      <li class="nav-item">
        <a class="nav-link py-1 px-3 {{ Request::routeIs($routePrefix . '.assets.*') ? 'active' : 'text-dark' }}"
           href="{{ route($routePrefix . '.assets.index', $societyId ? ['society_id' => $societyId] : []) }}">
          <i class="bi bi-qr-code-scan me-1"></i> Assets & QR
        </a>
      </li>
      <li class="nav-item">
        <a class="nav-link py-1 px-3 {{ Request::routeIs($routePrefix . '.checklists.index') ? 'active' : 'text-dark' }}"
           href="{{ route($routePrefix . '.checklists.index', $societyId ? ['society_id' => $societyId] : []) }}">
          <i class="bi bi-card-checklist me-1"></i> Checklists
        </a>
      </li>
      <li class="nav-item">
        <a class="nav-link py-1 px-3 {{ Request::routeIs($routePrefix . '.checklists.logs') ? 'active' : 'text-dark' }}"
           href="{{ route($routePrefix . '.checklists.logs', $societyId ? ['society_id' => $societyId] : []) }}">
          <i class="bi bi-journal-check me-1"></i> Inspection Logs
        </a>
      </li>
      <li class="nav-item">
        <a class="nav-link py-1 px-3 {{ Request::routeIs($routePrefix . '.pm.*') ? 'active' : 'text-dark' }}"
           href="{{ route($routePrefix . '.pm.index', $societyId ? ['society_id' => $societyId] : []) }}">
          <i class="bi bi-calendar-check me-1"></i> Preventive / AMC
        </a>
      </li>
      <li class="nav-item">
        <a class="nav-link py-1 px-3 {{ Request::routeIs($routePrefix . '.work-orders.*') ? 'active' : 'text-dark' }}"
           href="{{ route($routePrefix . '.work-orders.index', $societyId ? ['society_id' => $societyId] : []) }}">
          <i class="bi bi-tools me-1"></i> Work Orders
        </a>
      </li>
    </ul>
  </div>
</div>

@if (session('success'))
  <div class="alert alert-success alert-dismissible fade show" role="alert">
    <i class="bi bi-check-circle me-1"></i> {{ session('success') }}
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
@endif

@if (session('error'))
  <div class="alert alert-danger alert-dismissible fade show" role="alert">
    <i class="bi bi-exclamation-triangle me-1"></i> {{ session('error') }}
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
@endif

@if ($errors->any())
  <div class="alert alert-danger alert-dismissible fade show" role="alert">
    <ul class="mb-0 ps-3">
      @foreach ($errors->all() as $err)
        <li>{{ $err }}</li>
      @endforeach
    </ul>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
@endif
