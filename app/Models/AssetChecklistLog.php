<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AssetChecklistLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'checklist_id',
        'asset_id',
        'society_id',
        'user_id',
        'actor_role',
        'responses',
        'photo_path',
        'qr_scanned',
        'latitude',
        'longitude',
        'overall_status',
        'notes',
        'source',
        'metadata',
        'inspected_at',
    ];

    protected $casts = [
        'responses'    => 'array',
        'qr_scanned'   => 'boolean',
        'metadata'     => 'array',
        'inspected_at' => 'datetime:Y-m-d H:i:s',
    ];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new \LogicException('Checklist inspection audit logs are immutable and cannot be modified.');
        });

        static::deleting(function () {
            throw new \LogicException('Checklist inspection audit logs are immutable and cannot be deleted.');
        });
    }

    protected $appends = [
        'photo_url',
    ];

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

    public function checklist()
    {
        return $this->belongsTo(AssetChecklist::class, 'checklist_id');
    }

    public function asset()
    {
        return $this->belongsTo(FacilityAsset::class, 'asset_id');
    }

    public function society()
    {
        return $this->belongsTo(Society::class);
    }

    public function inspector()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function workOrders()
    {
        return $this->hasMany(WorkOrder::class, 'checklist_log_id');
    }
}
