@extends($layout)

@section('title', 'Facility & Asset Overview')

@section('content')
<div class="container-fluid">
  @include('facility.partials.alerts-and-nav', [
    'pageTitle' => 'Facility & Asset Dashboard',
    'pageSubtitle' => 'Real-time overview of assets, preventive maintenance compliance, work orders, and expenses.',
  ])

  {{-- KPI Row --}}
  <div class="row g-3 mb-4">
    <div class="col-md-3 col-sm-6">
      <div class="card border-0 shadow-sm h-100">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-start">
            <div>
              <span class="text-muted small fw-semibold">Total Registered Assets</span>
              <h3 class="fw-bold mb-1 mt-1">{{ $analytics['total_assets'] }}</h3>
              <small class="text-success">{{ $analytics['active_assets'] }} Active</small>
              @if($analytics['under_maintenance_assets'] > 0)
                <small class="text-warning ms-2">• {{ $analytics['under_maintenance_assets'] }} In Repair</small>
              @endif
            </div>
            <div class="p-2 rounded bg-primary-subtle text-primary"><i class="bi bi-cpu fs-4"></i></div>
          </div>
        </div>
      </div>
    </div>

    <div class="col-md-3 col-sm-6">
      <div class="card border-0 shadow-sm h-100">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-start">
            <div>
              <span class="text-muted small fw-semibold">Open Work Orders</span>
              <h3 class="fw-bold mb-1 mt-1 text-danger">{{ $analytics['open_work_orders'] }}</h3>
              <small class="text-muted">{{ $analytics['pending_verification_wos'] }} Pending Verify • {{ $analytics['completed_work_orders'] }} Closed</small>
            </div>
            <div class="p-2 rounded bg-danger-subtle text-danger"><i class="bi bi-wrench-adjustable fs-4"></i></div>
          </div>
        </div>
      </div>
    </div>

    <div class="col-md-3 col-sm-6">
      <div class="card border-0 shadow-sm h-100">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-start">
            <div>
              <span class="text-muted small fw-semibold">PM / AMC Compliance</span>
              <h3 class="fw-bold mb-1 mt-1 {{ $analytics['overdue_pm'] > 0 ? 'text-danger' : 'text-success' }}">
                {{ $analytics['overdue_pm'] }} Overdue
              </h3>
              <small class="text-warning">{{ $analytics['due_soon_pm'] }} Due Soon • {{ $analytics['expiring_amc_assets'] }} AMC Expiring</small>
            </div>
            <div class="p-2 rounded bg-warning-subtle text-warning"><i class="bi bi-calendar-event fs-4"></i></div>
          </div>
        </div>
      </div>
    </div>

    <div class="col-md-3 col-sm-6">
      <div class="card border-0 shadow-sm h-100">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-start">
            <div>
              <span class="text-muted small fw-semibold">This Month Spend & MTTR</span>
              <h3 class="fw-bold mb-1 mt-1">₹{{ number_format($analytics['this_month_spend'], 0) }}</h3>
              <small class="text-muted">Avg Resolution (MTTR): <strong>{{ $analytics['avg_resolution_hours'] }} hrs</strong></small>
            </div>
            <div class="p-2 rounded bg-success-subtle text-success"><i class="bi bi-currency-rupee fs-4"></i></div>
          </div>
        </div>
      </div>
    </div>
  </div>

  {{-- Export Actions & Monthly Expense Chart --}}
  <div class="row g-3 mb-4">
    <div class="col-lg-8">
      <div class="card border-0 shadow-sm h-100">
        <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center">
          <h6 class="fw-bold mb-0">6-Month Maintenance Expense Trend (₹)</h6>
          <div class="d-flex gap-2">
            <a href="{{ route($routePrefix . '.export', array_filter(['type' => 'work_orders', 'society_id' => $societyId])) }}"
               class="btn btn-sm btn-outline-success">
              <i class="bi bi-file-earmark-excel me-1"></i> Export Work Orders
            </a>
            <a href="{{ route($routePrefix . '.export', array_filter(['type' => 'assets', 'society_id' => $societyId])) }}"
               class="btn btn-sm btn-outline-primary">
              <i class="bi bi-file-earmark-excel me-1"></i> Export Assets
            </a>
          </div>
        </div>
        <div class="card-body">
          <div id="facilitySpendChart" style="min-height: 250px;"></div>
        </div>
      </div>
    </div>

    <div class="col-lg-4">
      <div class="card border-0 shadow-sm h-100">
        <div class="card-header bg-white border-bottom">
          <h6 class="fw-bold mb-0">Top Breakdown Assets</h6>
        </div>
        <div class="card-body p-0">
          <ul class="list-group list-group-flush">
            @forelse($analytics['top_breakdown_assets'] as $topAsset)
              <li class="list-group-item d-flex justify-content-between align-items-center">
                <div>
                  <a href="{{ route($routePrefix . '.assets.show', $topAsset->id) }}" class="fw-semibold text-decoration-none">
                    {{ $topAsset->name }}
                  </a>
                  <div class="small text-muted">{{ $topAsset->asset_code }}</div>
                </div>
                <div class="text-end">
                  <span class="badge bg-danger-subtle text-danger">{{ $topAsset->breakdown_count }} faults</span>
                  <div class="small text-muted mt-1">₹{{ number_format((float)($topAsset->total_maintenance_cost ?? 0), 0) }}</div>
                </div>
              </li>
            @empty
              <li class="list-group-item text-center text-muted py-4">No breakdown records yet.</li>
            @endforelse
          </ul>
        </div>
      </div>
    </div>
  </div>

  {{-- Additional Graphs Row: Work Orders Status, Assets by Category, Inspection Health --}}
  <div class="row g-3 mb-4">
    <div class="col-lg-4">
      <div class="card border-0 shadow-sm h-100">
        <div class="card-header bg-white border-bottom">
          <h6 class="fw-bold mb-0">Work Orders by Status</h6>
        </div>
        <div class="card-body d-flex align-items-center justify-content-center">
          <div id="woStatusChart" class="w-100" style="min-height: 240px;"></div>
        </div>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="card border-0 shadow-sm h-100">
        <div class="card-header bg-white border-bottom">
          <h6 class="fw-bold mb-0">Assets by Category</h6>
        </div>
        <div class="card-body">
          <div id="assetCategoryChart" style="min-height: 240px;"></div>
        </div>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="card border-0 shadow-sm h-100">
        <div class="card-header bg-white border-bottom">
          <h6 class="fw-bold mb-0">30-Day Inspection Health</h6>
        </div>
        <div class="card-body d-flex align-items-center justify-content-center">
          <div id="inspectionHealthChart" class="w-100" style="min-height: 240px;"></div>
        </div>
      </div>
    </div>
  </div>

  {{-- Upcoming PM & Recent Work Orders --}}
  <div class="row g-3">
    <div class="col-lg-6">
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center">
          <h6 class="fw-bold mb-0">Upcoming & Overdue PM Schedules</h6>
          <a href="{{ route($routePrefix . '.pm.index', $societyId ? ['society_id' => $societyId] : []) }}" class="btn btn-sm btn-link">View All</a>
        </div>
        <div class="table-responsive">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th class="ps-3">Asset</th>
                <th>Task</th>
                <th>Due Date</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              @forelse($upcomingPms as $pm)
                <tr>
                  <td class="ps-3 fw-semibold">{{ $pm->asset?->name ?? 'N/A' }}</td>
                  <td>{{ $pm->title }}</td>
                  <td>{{ optional($pm->next_due_date)->format('d M Y') }}</td>
                  <td>
                    @if($pm->status === 'overdue')
                      <span class="badge bg-danger">Overdue</span>
                    @elseif($pm->status === 'due_soon')
                      <span class="badge bg-warning text-dark">Due Soon</span>
                    @else
                      <span class="badge bg-info text-dark">Scheduled</span>
                    @endif
                  </td>
                </tr>
              @empty
                <tr><td colspan="4" class="text-center text-muted py-4">No scheduled maintenance yet.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="col-lg-6">
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center">
          <h6 class="fw-bold mb-0">Recent Work Orders</h6>
          <a href="{{ route($routePrefix . '.work-orders.index', $societyId ? ['society_id' => $societyId] : []) }}" class="btn btn-sm btn-link">View All</a>
        </div>
        <div class="table-responsive">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th class="ps-3">WO #</th>
                <th>Title</th>
                <th>Priority</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              @forelse($recentWorkOrders as $wo)
                <tr>
                  <td class="ps-3">
                    <a href="{{ route($routePrefix . '.work-orders.show', $wo->id) }}" class="fw-bold">{{ $wo->wo_number }}</a>
                  </td>
                  <td class="text-truncate" style="max-width: 220px;">{{ $wo->title }}</td>
                  <td><span class="badge bg-{{ $wo->priority === 'urgent' ? 'danger' : ($wo->priority === 'high' ? 'warning text-dark' : 'secondary') }}">{{ ucfirst($wo->priority) }}</span></td>
                  <td><span class="badge bg-primary-subtle text-primary">{{ ucfirst(str_replace('_', ' ', $wo->status)) }}</span></td>
                </tr>
              @empty
                <tr><td colspan="4" class="text-center text-muted py-4">No work orders logged yet.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
  if (typeof ApexCharts === 'undefined') return;

  // 1. 6-Month Maintenance Spend Bar Chart
  var spendEl = document.querySelector('#facilitySpendChart');
  if (spendEl) {
    var spendData = @json($analytics['monthly_spend']);
    new ApexCharts(spendEl, {
      chart: { type: 'bar', height: 250, toolbar: { show: false } },
      series: [{ name: 'Maintenance Spend (₹)', data: spendData.map(d => d.amount) }],
      xaxis: { categories: spendData.map(d => d.label) },
      colors: ['#4A00E0'],
      plotOptions: { bar: { borderRadius: 6, columnWidth: '45%' } },
      dataLabels: { enabled: false }
    }).render();
  }

  // 2. Work Orders by Status Donut Chart
  var woEl = document.querySelector('#woStatusChart');
  if (woEl) {
    var woStatus = @json($analytics['work_orders_by_status']);
    new ApexCharts(woEl, {
      chart: { type: 'donut', height: 240 },
      series: Object.values(woStatus),
      labels: Object.keys(woStatus),
      colors: ['#ef4444', '#f59e0b', '#3b82f6', '#06b6d4', '#10b981'],
      legend: { position: 'bottom', fontSize: '12px' }
    }).render();
  }

  // 3. Assets by Category Horizontal Bar Chart
  var catEl = document.querySelector('#assetCategoryChart');
  if (catEl) {
    var catData = @json($analytics['assets_by_category']);
    new ApexCharts(catEl, {
      chart: { type: 'bar', height: 240, toolbar: { show: false } },
      series: [{ name: 'Assets', data: catData.map(d => d.count) }],
      xaxis: { categories: catData.map(d => d.label) },
      plotOptions: { bar: { horizontal: true, borderRadius: 4 } },
      colors: ['#0ea5e9'],
      dataLabels: { enabled: true }
    }).render();
  }

  // 4. 30-Day Inspection Health Donut Chart
  var healthEl = document.querySelector('#inspectionHealthChart');
  if (healthEl) {
    var healthData = @json($analytics['inspection_health']);
    new ApexCharts(healthEl, {
      chart: { type: 'donut', height: 240 },
      series: Object.values(healthData),
      labels: Object.keys(healthData),
      colors: ['#10b981', '#f59e0b', '#ef4444'],
      legend: { position: 'bottom', fontSize: '12px' }
    }).render();
  }
});
</script>
@endpush
