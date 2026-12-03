<?php

namespace App\Http\Controllers\Admin\Facility;

use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Facility\FacilityContextTrait;
use App\Models\AssetChecklistLog;
use App\Models\FacilityAsset;
use App\Models\PreventiveMaintenance;
use App\Models\WorkOrder;
use App\Services\FacilityService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class FacilityDashboardController extends Controller
{
    use FacilityContextTrait;

    public function __construct(protected FacilityService $facilityService)
    {
    }

    public function index(Request $request)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['facility_dashboard_index', 'facility_dashboard_show']);
        $societyId = $ctx['societyId'];

        $this->facilityService->syncPreventiveMaintenanceStatuses($societyId);
        $analytics = $this->facilityService->getAnalytics($societyId);

        $upcomingPms = PreventiveMaintenance::with(['asset.building', 'assignee'])
            ->when($societyId, fn($q) => $q->where('society_id', $societyId))
            ->whereIn('status', ['scheduled', 'due_soon', 'overdue'])
            ->orderBy('next_due_date')
            ->take(8)
            ->get();

        $recentWorkOrders = WorkOrder::with(['asset', 'building', 'assignee'])
            ->when($societyId, fn($q) => $q->where('society_id', $societyId))
            ->latest()
            ->take(8)
            ->get();

        $recentInspections = AssetChecklistLog::with(['asset', 'checklist', 'inspector'])
            ->when($societyId, fn($q) => $q->where('society_id', $societyId))
            ->latest('inspected_at')
            ->take(8)
            ->get();

        return view('facility.dashboard', array_merge($ctx, compact(
            'analytics',
            'upcomingPms',
            'recentWorkOrders',
            'recentInspections'
        )));
    }

    public function exportReport(Request $request)
    {
        $ctx = $this->resolveFacilityContext($request);
        $this->requireFacilityPermission($ctx, ['facility_dashboard_export', 'facility_dashboard_index']);
        $societyId = $ctx['societyId'];
        $type = $request->input('type', 'work_orders');

        if ($type === 'assets') {
            $rows = FacilityAsset::with(['society', 'building', 'location'])
                ->when($societyId, fn($q) => $q->where('society_id', $societyId))
                ->orderBy('name')
                ->get()
                ->map(fn($a) => [
                    $a->asset_code,
                    $a->name,
                    FacilityAsset::CATEGORIES[$a->category] ?? $a->category,
                    $a->society?->name ?? 'N/A',
                    $a->building?->name ?? '-',
                    $a->location?->name ?? '-',
                    $a->brand ?? '-',
                    $a->serial_number ?? '-',
                    optional($a->warranty_expiry)->format('Y-m-d') ?? '-',
                    optional($a->amc_end_date)->format('Y-m-d') ?? '-',
                    ucfirst(str_replace('_', ' ', $a->status)),
                ]);

            $columns = ['Asset Code', 'Asset Name', 'Category', 'Society', 'Building', 'Location', 'Brand', 'Serial No', 'Warranty Expiry', 'AMC End', 'Status'];
            return Excel::download(new ArrayExport($columns, $rows), 'facility_assets_report_' . now()->format('Ymd') . '.xlsx');
        }

        $rows = WorkOrder::with(['society', 'asset', 'building', 'assignee'])
            ->when($societyId, fn($q) => $q->where('society_id', $societyId))
            ->latest()
            ->get()
            ->map(fn($wo) => [
                $wo->wo_number,
                $wo->title,
                $wo->society?->name ?? 'N/A',
                $wo->building?->name ?? '-',
                $wo->asset?->name ?? '-',
                ucfirst($wo->work_type),
                ucfirst($wo->priority),
                ucfirst(str_replace('_', ' ', $wo->status)),
                $wo->assignee?->name ?? ($wo->vendor_name ?? 'Unassigned'),
                number_format((float) $wo->labor_cost, 2, '.', ''),
                number_format((float) $wo->parts_cost, 2, '.', ''),
                number_format((float) $wo->total_cost, 2, '.', ''),
                optional($wo->created_at)->format('Y-m-d H:i'),
                optional($wo->completed_at)->format('Y-m-d H:i') ?? '-',
            ]);

        $columns = ['WO #', 'Title', 'Society', 'Building', 'Asset', 'Type', 'Priority', 'Status', 'Assigned / Vendor', 'Labor Cost', 'Parts Cost', 'Total Cost', 'Created At', 'Completed At'];
        return Excel::download(new ArrayExport($columns, $rows), 'facility_work_orders_report_' . now()->format('Ymd') . '.xlsx');
    }
}
