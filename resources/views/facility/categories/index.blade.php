@extends($layout)

@section('title', 'Asset Categories')

@section('content')
<div class="container-fluid">
  @include('facility.partials.alerts-and-nav', [
    'pageTitle' => 'Asset Categories',
    'pageSubtitle' => 'Add, edit, or deactivate equipment categories for your society.',
  ])

  <div class="row g-3">
    <div class="col-lg-4">
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white border-bottom">
          <h6 class="fw-bold mb-0"><i class="bi bi-tags me-1 text-primary"></i> Add Category</h6>
        </div>
        <div class="card-body">
          <form method="POST" action="{{ route($routePrefix . '.categories.store') }}">
            @csrf
            @if($isSuperAdmin)
              <div class="mb-2">
                <label class="form-label small fw-semibold">Scope (Society)</label>
                <select name="society_id" class="form-select form-select-sm">
                  <option value="">Global (All Societies)</option>
                  @foreach($societies as $soc)
                    <option value="{{ $soc->id }}" {{ (int)($societyId ?? 0) === (int)$soc->id ? 'selected' : '' }}>{{ $soc->name }}</option>
                  @endforeach
                </select>
              </div>
            @endif
            <div class="mb-2">
              <label class="form-label small fw-semibold">Category Name <span class="text-danger">*</span></label>
              <input type="text" name="name" class="form-control form-control-sm" placeholder="e.g. EV Charging Station" required>
            </div>
            <div class="mb-3">
              <label class="form-label small fw-semibold">Code / Slug (Optional)</label>
              <input type="text" name="slug" class="form-control form-control-sm" placeholder="auto-generated if empty">
            </div>
            <button type="submit" class="btn btn-primary btn-sm w-100">Save Category</button>
          </form>
        </div>
      </div>
    </div>

    <div class="col-lg-8">
      <div class="card border-0 shadow-sm">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Category Name</th>
                <th>Code</th>
                <th>Scope</th>
                <th>Status</th>
                <th class="text-end">Actions</th>
              </tr>
            </thead>
            <tbody>
              @forelse($categories as $cat)
                <tr>
                  <td>
                    <form method="POST" action="{{ route($routePrefix . '.categories.update', $cat->id) }}" class="d-flex gap-2 align-items-center">
                      @csrf @method('PUT')
                      <input type="text" name="name" value="{{ $cat->name }}" class="form-control form-control-sm" {{ (!$isSuperAdmin && $cat->society_id === null) ? 'readonly' : '' }}>
                      @if($isSuperAdmin || $cat->society_id !== null)
                        <button type="submit" class="btn btn-outline-primary btn-sm">Save</button>
                      @endif
                    </form>
                  </td>
                  <td><code>{{ $cat->slug }}</code></td>
                  <td>{{ $cat->society ? $cat->society->name : 'Global' }}</td>
                  <td>
                    <span class="badge bg-{{ $cat->is_active ? 'success' : 'secondary' }}">{{ $cat->is_active ? 'Active' : 'Inactive' }}</span>
                  </td>
                  <td class="text-end">
                    @if($isSuperAdmin || $cat->society_id !== null)
                      <form method="POST" action="{{ route($routePrefix . '.categories.destroy', $cat->id) }}" class="d-inline" onsubmit="return confirm('Delete this category?')">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger btn-sm">Delete</button>
                      </form>
                    @else
                      <span class="text-muted small">Default</span>
                    @endif
                  </td>
                </tr>
              @empty
                <tr><td colspan="5" class="text-center text-muted py-4">No categories found.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>
@endsection
