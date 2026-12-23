<?php

namespace App\Console\Commands;

use App\Models\PreventiveMaintenance;
use App\Services\FacilityService;
use App\Services\SocietyNotificationService;
use Illuminate\Console\Command;

class SendPreventiveMaintenanceReminders extends Command
{
    protected $signature = 'facility:send-pm-reminders {--society_id= : Limit reminders to a specific society ID}';

    protected $description = 'Sync preventive maintenance due/overdue statuses and dispatch reminder notifications.';

    public function handle(FacilityService $facilityService): int
    {
        $societyId = $this->option('society_id') ? (int) $this->option('society_id') : null;

        $syncStats = $facilityService->syncPreventiveMaintenanceStatuses($societyId);

        $cutoff = now()->subHours(24);
        $dueSchedules = PreventiveMaintenance::with(['asset', 'assignee', 'society'])
            ->whereIn('status', ['due_soon', 'overdue'])
            ->when($societyId, fn($q) => $q->where('society_id', $societyId))
            ->where(function ($q) use ($cutoff) {
                $q->whereNull('last_reminded_at')
                  ->orWhere('last_reminded_at', '<', $cutoff);
            })
            ->get();

        $sentCount = 0;

        foreach ($dueSchedules as $pm) {
            $assetName = $pm->asset?->name ?? 'Facility Asset';
            $dueLabel = $pm->next_due_date ? $pm->next_due_date->format('d M Y') : 'N/A';
            $isOverdue = $pm->status === 'overdue';

            $title = $isOverdue
                ? "OVERDUE Maintenance: {$assetName}"
                : "Upcoming Service Due: {$assetName}";

            $body = "{$pm->title} is " . ($isOverdue ? "overdue (was due {$dueLabel})" : "due on {$dueLabel}") . ".";

            SocietyNotificationService::notifyAdmins(
                $pm->society_id,
                $title,
                $body,
                'facility_pm_reminder',
                [
                    'screen'       => 'facility_pm_detail',
                    'pm_id'        => (string) $pm->id,
                    'asset_id'     => (string) $pm->asset_id,
                    'status'       => $pm->status,
                    'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
                ]
            );

            if ($pm->assignee) {
                SocietyNotificationService::notifyUser(
                    $pm->assignee,
                    $title,
                    $body,
                    'facility_pm_reminder',
                    [
                        'screen'       => 'facility_pm_detail',
                        'pm_id'        => (string) $pm->id,
                        'asset_id'     => (string) $pm->asset_id,
                        'status'       => $pm->status,
                        'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
                    ]
                );
            }

            $pm->update(['last_reminded_at' => now()]);
            $sentCount++;
        }

        $this->info("PM statuses synced (due_soon: {$syncStats['due_soon']}, overdue: {$syncStats['overdue']}). Reminders dispatched: {$sentCount}.");

        return self::SUCCESS;
    }
}
