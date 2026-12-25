<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WorkOrder extends Model
{
    use HasFactory;

    protected $fillable = [
        'wo_number',
        'society_id',
        'asset_id',
        'building_id',
        'location_id',
        'ticket_id',
        'checklist_log_id',
        'preventive_maintenance_id',
        'created_by',
        'assigned_to',
        'vendor_name',
        'vendor_phone',
        'title',
        'description',
        'priority',
        'work_type',
        'status',
        'before_photo',
        'after_photo',
        'spare_parts_used',
        'labor_cost',
        'parts_cost',
        'total_cost',
        'is_payable',
        'payout_amount',
        'payout_payment_id',
        'started_at',
        'completed_at',
        'verified_by',
        'verified_at',
        'resolution_notes',
    ];

    protected $casts = [
        'spare_parts_used' => 'array',
        'labor_cost'       => 'decimal:2',
        'parts_cost'       => 'decimal:2',
        'total_cost'       => 'decimal:2',
        'is_payable'       => 'boolean',
        'payout_amount'    => 'decimal:2',
        'started_at'       => 'datetime:Y-m-d H:i:s',
        'completed_at'     => 'datetime:Y-m-d H:i:s',
        'verified_at'      => 'datetime:Y-m-d H:i:s',
    ];

    protected $appends = [
        'before_photo_url',
        'after_photo_url',
    ];

    public const WORK_TYPES = [
        'breakdown'    => 'Breakdown / Repair',
        'preventive'   => 'Preventive Service',
        'inspection'   => 'Inspection Follow-up',
        'installation' => 'Installation / Upgrade',
        'other'        => 'Other Maintenance',
    ];

    protected function serializeDate(\DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }

    public function getBeforePhotoUrlAttribute(): ?string
    {
        if (!$this->before_photo) {
            return null;
        }
        if (str_starts_with($this->before_photo, 'http://') || str_starts_with($this->before_photo, 'https://')) {
            return $this->before_photo;
        }
        return asset('storage/' . $this->before_photo);
    }

    public function getAfterPhotoUrlAttribute(): ?string
    {
        if (!$this->after_photo) {
            return null;
        }
        if (str_starts_with($this->after_photo, 'http://') || str_starts_with($this->after_photo, 'https://')) {
            return $this->after_photo;
        }
        return asset('storage/' . $this->after_photo);
    }

    public function society()
    {
        return $this->belongsTo(Society::class);
    }

    public function asset()
    {
        return $this->belongsTo(FacilityAsset::class, 'asset_id');
    }

    public function building()
    {
        return $this->belongsTo(FacilityBuilding::class, 'building_id');
    }

    public function location()
    {
        return $this->belongsTo(FacilityLocation::class, 'location_id');
    }

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }

    public function checklistLog()
    {
        return $this->belongsTo(AssetChecklistLog::class, 'checklist_log_id');
    }

    public function preventiveMaintenance()
    {
        return $this->belongsTo(PreventiveMaintenance::class, 'preventive_maintenance_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function logs()
    {
        return $this->hasMany(WorkOrderLog::class, 'work_order_id')->latest();
    }
}
