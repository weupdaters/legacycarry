<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FacilityAssetCategory extends Model
{
    use HasFactory;

    protected $fillable = [
        'society_id',
        'slug',
        'name',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function society()
    {
        return $this->belongsTo(Society::class);
    }
}
