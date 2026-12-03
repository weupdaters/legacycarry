<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FacilityLocation extends Model
{
    use HasFactory;

    protected $fillable = [
        'society_id',
        'building_id',
        'flat_id',
        'name',
        'floor_number',
        'area_type',
        'description',
        'status',
    ];

    public const AREA_TYPES = [
        'floor'        => 'Floor',
        'lobby'        => 'Lift Lobby',
        'basement'     => 'Basement',
        'terrace'      => 'Terrace / Roof',
        'utility_room' => 'Utility / Machine Room',
        'park'         => 'Park / Garden',
        'pool'         => 'Swimming Pool',
        'gym'          => 'Gymnasium',
        'gate'         => 'Entry / Exit Gate',
        'other'        => 'Other Common Area',
    ];

    public function society()
    {
        return $this->belongsTo(Society::class);
    }

    public function building()
    {
        return $this->belongsTo(FacilityBuilding::class, 'building_id');
    }

    public function flat()
    {
        return $this->belongsTo(Flat::class);
    }

    public function assets()
    {
        return $this->hasMany(FacilityAsset::class, 'location_id');
    }
}
