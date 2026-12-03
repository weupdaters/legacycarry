<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FacilityBuilding extends Model
{
    use HasFactory;

    protected $fillable = [
        'society_id',
        'name',
        'code',
        'building_type',
        'floors_count',
        'description',
        'status',
    ];

    protected $casts = [
        'floors_count' => 'integer',
    ];

    public const TYPES = [
        'residential_tower' => 'Residential Tower',
        'commercial_block'  => 'Commercial Block',
        'common_area'       => 'Common Area',
        'utility_room'      => 'Utility Room',
        'amenity_zone'      => 'Amenity Zone',
    ];

    public function society()
    {
        return $this->belongsTo(Society::class);
    }

    public function locations()
    {
        return $this->hasMany(FacilityLocation::class, 'building_id');
    }

    public function assets()
    {
        return $this->hasMany(FacilityAsset::class, 'building_id');
    }

    public function workOrders()
    {
        return $this->hasMany(WorkOrder::class, 'building_id');
    }
}
