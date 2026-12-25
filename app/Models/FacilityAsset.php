<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FacilityAsset extends Model
{
    use HasFactory;

    protected $fillable = [
        'society_id',
        'building_id',
        'location_id',
        'asset_code',
        'qr_token',
        'name',
        'category',
        'brand',
        'model_number',
        'serial_number',
        'purchase_date',
        'purchase_cost',
        'warranty_expiry',
        'amc_vendor_name',
        'amc_vendor_phone',
        'amc_vendor_email',
        'amc_start_date',
        'amc_end_date',
        'status',
        'invoice_path',
        'photo_path',
        'notes',
    ];

    protected $casts = [
        'purchase_date'   => 'date:Y-m-d',
        'warranty_expiry' => 'date:Y-m-d',
        'amc_start_date'  => 'date:Y-m-d',
        'amc_end_date'    => 'date:Y-m-d',
        'purchase_cost'   => 'decimal:2',
    ];

    protected $appends = [
        'photo_url',
        'invoice_url',
    ];

    public const CATEGORIES = [
        'lift'           => 'Lift / Elevator',
        'dg_set'         => 'DG Set / Generator',
        'water_pump'     => 'Water Pump / Motor',
        'stp'            => 'STP / Water Treatment',
        'fire_safety'    => 'Fire Safety System',
        'hvac'           => 'HVAC / Chiller / AC',
        'transformer'    => 'Transformer / Electrical Panel',
        'gym_equipment'  => 'Gym Equipment',
        'pool_equipment' => 'Pool Filtration / Pump',
        'cctv'           => 'CCTV / Security System',
        'solar'          => 'Solar Power System',
        'other'          => 'Other Equipment',
    ];

    public const STATUSES = [
        'active'            => 'Active',
        'under_maintenance' => 'Under Maintenance',
        'out_of_service'    => 'Out of Service',
        'retired'           => 'Retired',
    ];

    /**
     * Return merged global + society-specific active categories.
     */
    public static function allCategories(?int $societyId = null): array
    {
        $categories = self::CATEGORIES;

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('facility_asset_categories')) {
                $rows = FacilityAssetCategory::where('is_active', true)
                    ->where(function ($q) use ($societyId) {
                        $q->whereNull('society_id');
                        if ($societyId) {
                            $q->orWhere('society_id', $societyId);
                        }
                    })
                    ->orderByRaw('society_id IS NULL DESC')
                    ->orderBy('name')
                    ->get();

                if ($rows->isNotEmpty()) {
                    $dbMap = [];
                    foreach ($rows as $row) {
                        $dbMap[$row->slug] = $row->name;
                    }
                    return $dbMap;
                }
            }
        } catch (\Throwable $e) {
            // Fallback to hardcoded defaults if table isn't migrated yet
        }

        return $categories;
    }

    protected function serializeDate(\DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }

    public function getPhotoUrlAttribute(): ?string
    {
        if (!$this->photo_path) {
            return null;
        }
        if (str_starts_with($this->photo_path, 'http://') || str_starts_with($this->photo_path, 'https://')) {
            return $this->photo_path;
        }
        return asset('storage/' . $this->photo_path);
    }

    public function getInvoiceUrlAttribute(): ?string
    {
        if (!$this->invoice_path) {
            return null;
        }
        if (str_starts_with($this->invoice_path, 'http://') || str_starts_with($this->invoice_path, 'https://')) {
            return $this->invoice_path;
        }
        return asset('storage/' . $this->invoice_path);
    }

    public function getQrPayloadAttribute(): string
    {
        return 'LEGACY_ASSET:' . $this->qr_token;
    }

    public function society()
    {
        return $this->belongsTo(Society::class);
    }

    public function building()
    {
        return $this->belongsTo(FacilityBuilding::class, 'building_id');
    }

    public function location()
    {
        return $this->belongsTo(FacilityLocation::class, 'location_id');
    }

    public function checklists()
    {
        return $this->hasMany(AssetChecklist::class, 'asset_id');
    }

    public function checklistLogs()
    {
        return $this->hasMany(AssetChecklistLog::class, 'asset_id')->latest('inspected_at');
    }

    public function preventiveMaintenances()
    {
        return $this->hasMany(PreventiveMaintenance::class, 'asset_id');
    }

    public function workOrders()
    {
        return $this->hasMany(WorkOrder::class, 'asset_id')->latest();
    }
}
