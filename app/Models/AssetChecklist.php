<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AssetChecklist extends Model
{
    use HasFactory;

    protected $fillable = [
        'society_id',
        'asset_id',
        'category',
        'title',
        'description',
        'frequency',
        'items',
        'requires_photo',
        'requires_qr_scan',
        'is_active',
        'created_by',
        'assigned_to',
    ];

    protected $casts = [
        'items'            => 'array',
        'requires_photo'   => 'boolean',
        'requires_qr_scan' => 'boolean',
        'is_active'        => 'boolean',
    ];

    public function society()
    {
        return $this->belongsTo(Society::class);
    }

    public function asset()
    {
        return $this->belongsTo(FacilityAsset::class, 'asset_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function logs()
    {
        return $this->hasMany(AssetChecklistLog::class, 'checklist_id')->latest('inspected_at');
    }
}
