<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\ResidentAssignment;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Str;

class SocietyNotificationService
{
    /**
     * Send notification to a single user (Database + FCM Push).
     */
    public static function notifyUser(User $user, string $title, string $message, string $type, array $meta = [], ?string $image = null): void
    {
        if (!$user->is_active || !empty($user->deleted_at)) {
            return;
        }

        // 1. AppNotification (notifications table)
        try {
            AppNotification::create([
                'title' => $title,
                'description' => $message,
                'image' => $image,
                'sent_to' => $user->id,
                'meta' => array_merge($meta, [
                    'type' => $type,
                    'timestamp' => now()->toIso8601String(),
                ]),
            ]);
        } catch (\Throwable $e) {
            \Log::error('SocietyNotificationService AppNotification error: ' . $e->getMessage());
        }

        // 2. UserNotification table (if active)
        try {
            UserNotification::create([
                'user_id' => $user->id,
                'title' => $title,
                'message' => $message,
                'image' => $image,
                'type' => $type,
            ]);
        } catch (\Throwable $e) {
            // Optional table fallback
        }

        // 3. FCM Push Notification
        if (!empty($user->fcm_token) && function_exists('send_push_notification')) {
            try {
                send_push_notification(
                    $user->fcm_token,
                    $title,
                    Str::limit($message, 150),
                    array_merge($meta, ['type' => $type]),
                    $image
                );
            } catch (\Throwable $e) {
                \Log::warning('SocietyNotificationService FCM error: ' . $e->getMessage());
            }
        }
    }

    /**
     * Notify all residents of a specific society.
     */
    public static function notifySocietyResidents(int $societyId, string $title, string $message, string $type, array $meta = [], ?string $image = null): void
    {
        $residents = User::where(function ($q) use ($societyId) {
            $q->where('user_society_id', $societyId)
              ->orWhereHas('details', function ($dq) use ($societyId) {
                  $dq->where('society_id', $societyId);
              })
              ->orWhereHas('residentAssignment', function ($rq) use ($societyId) {
                  $rq->where('society_id', $societyId);
              });
        })->where('role', 'customer')->get();

        foreach ($residents as $resident) {
            self::notifyUser($resident, $title, $message, $type, $meta, $image);
        }
    }

    /**
     * Notify society admins or super admins.
     */
    public static function notifyAdmins(int $societyId, string $title, string $message, string $type, array $meta = []): void
    {
        $hasPermissionTables = \Illuminate\Support\Facades\Schema::hasTable('permissions')
            && \Illuminate\Support\Facades\Schema::hasTable('permission_user');

        $facilityModules = [
            'facility_dashboard',
            'facility_building',
            'facility_asset',
            'facility_checklist',
            'preventive_maintenance',
            'work_order',
        ];

        $adminsQuery = User::where('is_active', true)
            ->where(function ($dq) {
                if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'deleted_at')) {
                    $dq->whereNull('deleted_at');
                }
            })
            ->where(function ($q) use ($societyId, $hasPermissionTables, $facilityModules) {
                $q->where('role', 'super_admin')
                    ->orWhere(function ($sq) use ($societyId, $hasPermissionTables, $facilityModules) {
                        $sq->where(function ($mem) use ($societyId) {
                            $mem->where('user_society_id', $societyId);
                            if (\Illuminate\Support\Facades\Schema::hasTable('user_details')) {
                                $mem->orWhereHas('details', fn ($dq) => $dq->where('society_id', $societyId));
                            }
                            if (\Illuminate\Support\Facades\Schema::hasTable('resident_assignments')) {
                                $mem->orWhereHas('residentAssignment', fn ($rq) => $rq->where('society_id', $societyId));
                            }
                        })->where(function ($permQ) use ($hasPermissionTables, $facilityModules) {
                            if ($hasPermissionTables) {
                                $permQ->whereExists(function ($sub) use ($facilityModules) {
                                    $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                                        ->from('permission_user')
                                        ->join('permissions', 'permissions.id', '=', 'permission_user.permission_id')
                                        ->whereColumn('permission_user.user_id', 'users.id')
                                        ->where(function ($pq) use ($facilityModules) {
                                            $pq->where('permissions.permission_code', 'resident_index')
                                                ->orWhereIn('permissions.module', $facilityModules);
                                        });
                                });
                            } else {
                                $permQ->where('role', 'resident');
                            }
                        });
                    });
            });

        $admins = $adminsQuery->get()->unique('id');

        foreach ($admins as $admin) {
            self::notifyUser($admin, $title, $message, $type, $meta);
        }
    }
}
