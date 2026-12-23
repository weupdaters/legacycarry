<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WorkOrderLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'work_order_id',
        'society_id',
        'user_id',
        'actor_role',
        'action',
        'from_status',
        'to_status',
        'notes',
        'source',
        'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new \LogicException('Work order audit logs are immutable and cannot be modified.');
        });

        static::deleting(function () {
            throw new \LogicException('Work order audit logs are immutable and cannot be deleted.');
        });
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
