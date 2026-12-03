<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PreventiveMaintenance extends Model
{
    use HasFactory;

    protected $fillable = [
        'society_id',
        'asset_id',
        'title',
        'description',
        'maintenance_type',
        'frequency_days',
        'last_service_date',
        'next_due_date',
        'reminder_days_before',
        'vendor_name',
        'vendor_phone',
        'assigned_to',
        'estimated_cost',
        'status',
        'last_reminded_at',
    ];

    protected $casts = [
        'frequency_days'       => 'integer',
        'reminder_days_before' => 'integer',
        'last_service_date'    => 'date:Y-m-d',
        'next_due_date'        => 'date:Y-m-d',
        'estimated_cost'       => 'decimal:2',
        'last_reminded_at'     => 'datetime:Y-m-d H:i:s',
    ];

    public const TYPES = [
        'preventive'            => 'Preventive Service',
        'amc_service'           => 'AMC Vendor Service',
        'statutory_inspection'  => 'Statutory / Fire Safety Inspection',
        'calibration'           => 'Calibration & Testing',
    ];

    protected function serializeDate(\DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }

    public function society()
    {
        return $this->belongsTo(Society::class);
    }

    public function asset()
    {
        return $this->belongsTo(FacilityAsset::class, 'asset_id');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function workOrders()
    {
        return $this->hasMany(WorkOrder::class, 'preventive_maintenance_id');
    }
}
