<?php

namespace App\Services;

use App\Models\AssetChecklist;
use App\Models\AssetChecklistLog;
use App\Models\FacilityAsset;
use App\Models\PreventiveMaintenance;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderLog;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class FacilityService
{
    public function __construct(protected QrCodeService $qrService)
    {
    }

    /**
     * Resolve effective society ID for any user (super_admin may filter/choose any society).
     */
    public static function resolveSocietyId(User $user, ?int $requestedSocietyId = null): ?int
    {
        if ($user->role === 'super_admin') {
            return $requestedSocietyId ?: AmenityBookingService::getUserSocietyId($user);
        }

        return AmenityBookingService::getUserSocietyId($user);
    }

    /**
     * Generate unique asset code like AST-LIFT-2612-A1B2.
     */
    public function generateAssetCode(int $societyId, string $category = 'other'): string
    {
        $prefix = strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', $category) ?: 'AST', 0, 4));
        do {
            $code = sprintf('AST-%s-%d-%s', $prefix, $societyId, strtoupper(Str::random(4)));
        } while (FacilityAsset::where('asset_code', $code)->exists());

        return $code;
    }

    /**
     * Generate globally unique QR token for an asset.
     */
    public function generateQrToken(): string
    {
        do {
            $token = (string) Str::uuid();
        } while (FacilityAsset::where('qr_token', $token)->exists());

        return $token;
    }

    /**
     * Lookup asset by scanned QR payload or asset_code, optionally scoped to society.
     */
    public function findAssetByQr(string $payload, ?int $societyId = null): ?FacilityAsset
    {
        $token = $this->qrService->extractToken($payload);

        $query = FacilityAsset::with(['society', 'building', 'location'])
            ->where(function ($q) use ($token) {
                $q->where('qr_token', $token)
                  ->orWhere('asset_code', $token);
            });

        if ($societyId) {
            $query->where('society_id', $societyId);
        }

        return $query->first();
    }

    /**
     * Fetch active checklists applicable to an asset (asset-specific OR category-level).
     */
    public function getChecklistsForAsset(FacilityAsset $asset): Collection
    {
        return AssetChecklist::where('society_id', $asset->society_id)
            ->where('is_active', true)
            ->where(function ($q) use ($asset) {
                $q->where('asset_id', $asset->id)
                  ->orWhere(function ($cq) use ($asset) {
                      $cq->whereNull('asset_id')
                         ->where('category', $asset->category);
                  });
            })
            ->orderByRaw('CASE WHEN asset_id IS NOT NULL THEN 0 ELSE 1 END')
            ->orderBy('frequency')
            ->get();
    }

    /**
     * Submit an asset inspection checklist log and optionally auto-raise a work order on critical fault.
     */
    public function submitChecklist(
        FacilityAsset $asset,
        AssetChecklist $checklist,
        User $inspector,
        array $data,
        ?UploadedFile $photo = null
    ): array {
        if ((int) $checklist->society_id !== (int) $asset->society_id) {
            throw new InvalidArgumentException('Checklist does not belong to the same society as the asset.');
        }

        if ($checklist->requires_qr_scan && empty($data['qr_scanned'])) {
            throw new InvalidArgumentException('QR code scan is required before submitting this checklist.');
        }

        $photoPath = null;
        if ($photo instanceof UploadedFile) {
            $photoPath = $photo->store('facility/checklists', 'public');
        } elseif (!empty($data['photo_path'])) {
            $photoPath = $data['photo_path'];
        }

        if ($checklist->requires_photo && !$photoPath) {
            throw new InvalidArgumentException('Live inspection photo is required for this checklist.');
        }

        $responses = $data['responses'] ?? [];
        if (is_string($responses)) {
            $decoded = json_decode($responses, true);
            $responses = is_array($decoded) ? $decoded : [];
        }

        // Validate required checklist items
        foreach (($checklist->items ?? []) as $item) {
            $key = $item['key'] ?? null;
            if ($key && !empty($item['required']) && (!array_key_exists($key, $responses) || $responses[$key] === '' || $responses[$key] === null)) {
                throw new InvalidArgumentException("Checklist item '{$item['label']}' is required.");
            }
        }

        return DB::transaction(function () use ($asset, $checklist, $inspector, $data, $responses, $photoPath) {
            $overallStatus = $data['overall_status'] ?? 'ok';

            $log = AssetChecklistLog::create([
                'checklist_id'   => $checklist->id,
                'asset_id'       => $asset->id,
                'society_id'     => $asset->society_id,
                'user_id'        => $inspector->id,
                'responses'      => $responses,
                'photo_path'     => $photoPath,
                'qr_scanned'     => (bool) ($data['qr_scanned'] ?? false),
                'latitude'       => $data['latitude'] ?? null,
                'longitude'      => $data['longitude'] ?? null,
                'overall_status' => $overallStatus,
                'notes'          => $data['notes'] ?? null,
                'inspected_at'   => now(),
            ]);

            $autoWorkOrder = null;

            // If critical fault reported, auto-create breakdown work order & notify admins
            if ($overallStatus === 'critical' || !empty($data['raise_work_order'])) {
                $autoWorkOrder = $this->createWorkOrder($inspector, [
                    'society_id'       => $asset->society_id,
                    'asset_id'         => $asset->id,
                    'building_id'      => $asset->building_id,
                    'location_id'      => $asset->location_id,
                    'checklist_log_id' => $log->id,
                    'title'            => "Inspection Fault: {$asset->name} ({$checklist->title})",
                    'description'      => $data['notes'] ?? 'Critical issue flagged during checklist inspection.',
                    'priority'         => $overallStatus === 'critical' ? 'urgent' : 'high',
                    'work_type'        => 'breakdown',
                ]);
            } elseif ($overallStatus === 'attention_needed') {
                SocietyNotificationService::notifyAdmins(
                    $asset->society_id,
                    "Attention Needed: {$asset->name}",
                    "{$inspector->name} flagged an attention item on {$checklist->title}.",
                    'facility_checklist_attention',
                    ['asset_id' => (string) $asset->id, 'checklist_log_id' => (string) $log->id]
                );
            }

            return [
                'log'        => $log->load(['checklist', 'asset', 'inspector']),
                'work_order' => $autoWorkOrder,
            ];
        });
    }

    /**
     * Synchronize statuses (due_soon / overdue) across scheduled preventive maintenance records.
     */
    public function syncPreventiveMaintenanceStatuses(?int $societyId = null): array
    {
        $today = Carbon::today();
        $updatedDueSoon = 0;
        $updatedOverdue = 0;

        $query = PreventiveMaintenance::whereIn('status', ['scheduled', 'due_soon', 'overdue']);
        if ($societyId) {
            $query->where('society_id', $societyId);
        }

        foreach ($query->get() as $pm) {
            $dueDate = Carbon::parse($pm->next_due_date)->startOfDay();
            $reminderWindow = $dueDate->copy()->subDays((int) $pm->reminder_days_before);

            if ($dueDate->lt($today) && $pm->status !== 'overdue') {
                $pm->update(['status' => 'overdue']);
                $updatedOverdue++;
            } elseif ($dueDate->gte($today) && $today->gte($reminderWindow) && $pm->status !== 'due_soon') {
                $pm->update(['status' => 'due_soon']);
                $updatedDueSoon++;
            } elseif ($today->lt($reminderWindow) && $pm->status !== 'scheduled') {
                $pm->update(['status' => 'scheduled']);
            }
        }

        return [
            'due_soon' => $updatedDueSoon,
            'overdue'  => $updatedOverdue,
        ];
    }

    /**
     * Mark a preventive maintenance service completed and advance next_due_date.
     */
    public function completePreventiveMaintenance(PreventiveMaintenance $pm, User $actor, array $data = []): PreventiveMaintenance
    {
        return DB::transaction(function () use ($pm, $actor, $data) {
            $serviceDate = !empty($data['service_date'])
                ? Carbon::parse($data['service_date'])->startOfDay()
                : Carbon::today();

            $nextDueDate = $serviceDate->copy()->addDays(max(1, (int) $pm->frequency_days));

            // Optionally log an archived completed WorkOrder record for cost & audit trail
            if (!empty($data['log_work_order']) || !empty($data['actual_cost'])) {
                $cost = (float) ($data['actual_cost'] ?? $pm->estimated_cost ?? 0);
                $wo = $this->createWorkOrder($actor, [
                    'society_id'                => $pm->society_id,
                    'asset_id'                  => $pm->asset_id,
                    'building_id'               => $pm->asset?->building_id,
                    'location_id'               => $pm->asset?->location_id,
                    'preventive_maintenance_id' => $pm->id,
                    'assigned_to'               => $pm->assigned_to,
                    'vendor_name'               => $pm->vendor_name,
                    'vendor_phone'              => $pm->vendor_phone,
                    'title'                     => "PM Service: {$pm->title}",
                    'description'               => $data['notes'] ?? $pm->description ?? 'Scheduled preventive maintenance completed.',
                    'priority'                  => 'medium',
                    'work_type'                 => 'preventive',
                ]);

                $wo->update([
                    'status'           => 'completed',
                    'labor_cost'       => $cost,
                    'total_cost'       => $cost,
                    'started_at'       => now(),
                    'completed_at'     => now(),
                    'verified_by'      => $actor->id,
                    'verified_at'      => now(),
                    'resolution_notes' => $data['notes'] ?? 'Preventive maintenance service completed.',
                ]);

                WorkOrderLog::create([
                    'work_order_id' => $wo->id,
                    'user_id'       => $actor->id,
                    'action'        => 'verified',
                    'from_status'   => 'open',
                    'to_status'     => 'completed',
                    'notes'         => $data['notes'] ?? 'PM service logged as completed.',
                ]);
            }

            $pm->update([
                'last_service_date' => $serviceDate->toDateString(),
                'next_due_date'     => $nextDueDate->toDateString(),
                'status'            => 'scheduled',
                'last_reminded_at'  => null,
            ]);

            return $pm->fresh(['asset', 'assignee']);
        });
    }

    /**
     * Generate unique Work Order number e.g. WO-20261202-A1B2.
     */
    public function generateWorkOrderNumber(): string
    {
        do {
            $number = 'WO-' . now()->format('Ymd') . '-' . strtoupper(Str::random(4));
        } while (WorkOrder::where('wo_number', $number)->exists());

        return $number;
    }

    /**
     * Create a new Work Order and optionally assign immediately.
     */
    public function createWorkOrder(User $actor, array $data, ?UploadedFile $beforePhoto = null): WorkOrder
    {
        return DB::transaction(function () use ($actor, $data, $beforePhoto) {
            $asset = !empty($data['asset_id']) ? FacilityAsset::find($data['asset_id']) : null;
            $societyId = $data['society_id'] ?? $asset?->society_id ?? self::resolveSocietyId($actor);

            if (!$societyId) {
                throw new InvalidArgumentException('Society is required to create a work order.');
            }

            $beforePhotoPath = null;
            if ($beforePhoto instanceof UploadedFile) {
                $beforePhotoPath = $beforePhoto->store('facility/work-orders', 'public');
            }

            $initialStatus = !empty($data['assigned_to']) || !empty($data['vendor_name']) ? 'assigned' : 'open';

            $wo = WorkOrder::create([
                'wo_number'                 => $this->generateWorkOrderNumber(),
                'society_id'                => $societyId,
                'asset_id'                  => $asset?->id,
                'building_id'               => $data['building_id'] ?? $asset?->building_id,
                'location_id'               => $data['location_id'] ?? $asset?->location_id,
                'ticket_id'                 => $data['ticket_id'] ?? null,
                'checklist_log_id'          => $data['checklist_log_id'] ?? null,
                'preventive_maintenance_id' => $data['preventive_maintenance_id'] ?? null,
                'created_by'                => $actor->id,
                'assigned_to'               => $data['assigned_to'] ?? null,
                'vendor_name'               => $data['vendor_name'] ?? null,
                'vendor_phone'              => $data['vendor_phone'] ?? null,
                'title'                     => $data['title'],
                'description'               => $data['description'] ?? null,
                'priority'                  => $data['priority'] ?? 'medium',
                'work_type'                 => $data['work_type'] ?? 'breakdown',
                'status'                    => $initialStatus,
                'before_photo'              => $beforePhotoPath,
            ]);

            if ($asset && ($data['work_type'] ?? 'breakdown') === 'breakdown' && $asset->status === 'active') {
                $asset->update(['status' => 'under_maintenance']);
            }

            WorkOrderLog::create([
                'work_order_id' => $wo->id,
                'user_id'       => $actor->id,
                'action'        => 'created',
                'from_status'   => null,
                'to_status'     => $initialStatus,
                'notes'         => 'Work order created.',
            ]);

            SocietyNotificationService::notifyAdmins(
                $societyId,
                "Work Order #{$wo->wo_number}",
                "{$wo->title} ({$wo->priority} priority)",
                'work_order_created',
                ['work_order_id' => (string) $wo->id, 'wo_number' => $wo->wo_number]
            );

            if (!empty($wo->assigned_to)) {
                $assignee = User::find($wo->assigned_to);
                if ($assignee) {
                    SocietyNotificationService::notifyUser(
                        $assignee,
                        "Assigned Work Order #{$wo->wo_number}",
                        "You have been assigned: {$wo->title}",
                        'work_order_assigned',
                        ['work_order_id' => (string) $wo->id, 'wo_number' => $wo->wo_number]
                    );
                }
            }

            return $wo->fresh(['asset', 'building', 'location', 'assignee', 'logs']);
        });
    }

    /**
     * Create a Work Order directly from an existing Resident Helpdesk Ticket.
     */
    public function createWorkOrderFromTicket(Ticket $ticket, User $actor, array $overrides = []): WorkOrder
    {
        if ($ticket->workOrder()->whereNotIn('status', ['cancelled'])->exists()) {
            throw new InvalidArgumentException("Ticket #{$ticket->ticket_number} already has an active Work Order.");
        }

        $wo = $this->createWorkOrder($actor, [
            'society_id'   => $ticket->society_id,
            'asset_id'     => $overrides['asset_id'] ?? $ticket->asset_id,
            'building_id'  => $overrides['building_id'] ?? $ticket->building_id,
            'location_id'  => $overrides['location_id'] ?? $ticket->location_id,
            'ticket_id'    => $ticket->id,
            'assigned_to'  => $overrides['assigned_to'] ?? $ticket->assigned_to,
            'vendor_name'  => $overrides['vendor_name'] ?? null,
            'vendor_phone' => $overrides['vendor_phone'] ?? null,
            'title'        => $overrides['title'] ?? "[{$ticket->ticket_number}] {$ticket->title}",
            'description'  => $overrides['description'] ?? $ticket->description,
            'priority'     => $overrides['priority'] ?? $ticket->priority ?? 'medium',
            'work_type'    => $overrides['work_type'] ?? 'breakdown',
        ]);

        if ($ticket->status === 'open') {
            $ticket->update(['status' => 'in_progress']);
        }

        return $wo;
    }

    /**
     * Assign or reassign a Work Order to staff or external vendor.
     */
    public function assignWorkOrder(
        WorkOrder $wo,
        User $actor,
        ?int $assignedTo,
        ?string $vendorName = null,
        ?string $vendorPhone = null,
        ?string $notes = null
    ): WorkOrder {
        if (in_array($wo->status, ['completed', 'cancelled'], true)) {
            throw new InvalidArgumentException('Cannot reassign a completed or cancelled work order.');
        }

        return DB::transaction(function () use ($wo, $actor, $assignedTo, $vendorName, $vendorPhone, $notes) {
            $fromStatus = $wo->status;
            $toStatus = $wo->status === 'open' ? 'assigned' : $wo->status;

            $wo->update([
                'assigned_to'  => $assignedTo,
                'vendor_name'  => $vendorName,
                'vendor_phone' => $vendorPhone,
                'status'       => $toStatus,
            ]);

            WorkOrderLog::create([
                'work_order_id' => $wo->id,
                'user_id'       => $actor->id,
                'action'        => 'assigned',
                'from_status'   => $fromStatus,
                'to_status'     => $toStatus,
                'notes'         => $notes ?: ('Assigned to ' . ($assignedTo ? User::find($assignedTo)?->name : ($vendorName ?? 'staff'))),
            ]);

            if ($assignedTo) {
                $assignee = User::find($assignedTo);
                if ($assignee) {
                    SocietyNotificationService::notifyUser(
                        $assignee,
                        "Assigned Work Order #{$wo->wo_number}",
                        "Please attend: {$wo->title}",
                        'work_order_assigned',
                        ['work_order_id' => (string) $wo->id, 'wo_number' => $wo->wo_number]
                    );
                }
            }

            return $wo->fresh(['assignee', 'logs']);
        });
    }

    /**
     * Staff starts work on an assigned/open work order.
     */
    public function startWorkOrder(WorkOrder $wo, User $actor, ?UploadedFile $beforePhoto = null, ?string $notes = null): WorkOrder
    {
        if (!in_array($wo->status, ['open', 'assigned'], true)) {
            throw new InvalidArgumentException("Work order cannot be started from status '{$wo->status}'.");
        }

        return DB::transaction(function () use ($wo, $actor, $beforePhoto, $notes) {
            $fromStatus = $wo->status;
            $update = [
                'status'      => 'in_progress',
                'started_at'  => $wo->started_at ?? now(),
                'assigned_to' => $wo->assigned_to ?? $actor->id,
            ];

            if ($beforePhoto instanceof UploadedFile) {
                $update['before_photo'] = $beforePhoto->store('facility/work-orders', 'public');
            }

            $wo->update($update);

            WorkOrderLog::create([
                'work_order_id' => $wo->id,
                'user_id'       => $actor->id,
                'action'        => 'started',
                'from_status'   => $fromStatus,
                'to_status'     => 'in_progress',
                'notes'         => $notes ?? 'Work started by technician.',
            ]);

            return $wo->fresh(['logs']);
        });
    }

    /**
     * Staff marks a work order complete with spare parts & cost breakdown.
     */
    public function completeWorkOrder(WorkOrder $wo, User $actor, array $data, ?UploadedFile $afterPhoto = null): WorkOrder
    {
        if (in_array($wo->status, ['completed', 'cancelled'], true)) {
            throw new InvalidArgumentException("Work order is already {$wo->status}.");
        }

        return DB::transaction(function () use ($wo, $actor, $data, $afterPhoto) {
            $fromStatus = $wo->status;

            $parts = $data['spare_parts_used'] ?? [];
            if (is_string($parts)) {
                $decoded = json_decode($parts, true);
                $parts = is_array($decoded) ? $decoded : [];
            }

            $normalizedParts = [];
            $partsCost = 0.0;
            foreach ($parts as $part) {
                if (empty($part['name'])) {
                    continue;
                }
                $qty = max(1, (float) ($part['qty'] ?? 1));
                $unitCost = max(0, (float) ($part['unit_cost'] ?? 0));
                $lineTotal = round($qty * $unitCost, 2);
                $partsCost += $lineTotal;
                $normalizedParts[] = [
                    'name'       => $part['name'],
                    'qty'        => $qty,
                    'unit_cost'  => $unitCost,
                    'line_total' => $lineTotal,
                ];
            }

            if (isset($data['parts_cost']) && empty($normalizedParts)) {
                $partsCost = max(0, (float) $data['parts_cost']);
            }

            $laborCost = max(0, (float) ($data['labor_cost'] ?? 0));
            $totalCost = round($laborCost + $partsCost, 2);

            $afterPhotoPath = $wo->after_photo;
            if ($afterPhoto instanceof UploadedFile) {
                $afterPhotoPath = $afterPhoto->store('facility/work-orders', 'public');
            }

            $autoVerify = !empty($data['auto_verify']) && ($actor->role === 'super_admin' || has_permission('work_order_verify') || has_permission('work_order_edit'));
            $nextStatus = $autoVerify ? 'completed' : 'pending_verification';

            $wo->update([
                'status'           => $nextStatus,
                'after_photo'      => $afterPhotoPath,
                'spare_parts_used' => $normalizedParts ?: null,
                'labor_cost'       => $laborCost,
                'parts_cost'       => round($partsCost, 2),
                'total_cost'       => $totalCost,
                'started_at'       => $wo->started_at ?? now(),
                'completed_at'     => now(),
                'verified_by'      => $autoVerify ? $actor->id : null,
                'verified_at'      => $autoVerify ? now() : null,
                'resolution_notes' => $data['resolution_notes'] ?? $wo->resolution_notes,
            ]);

            WorkOrderLog::create([
                'work_order_id' => $wo->id,
                'user_id'       => $actor->id,
                'action'        => $autoVerify ? 'verified' : 'completed',
                'from_status'   => $fromStatus,
                'to_status'     => $nextStatus,
                'notes'         => $data['resolution_notes'] ?? 'Work marked completed.',
            ]);

            if ($autoVerify) {
                $this->syncPostVerificationLinks($wo, $actor);
            } else {
                SocietyNotificationService::notifyAdmins(
                    $wo->society_id,
                    "Work Order #{$wo->wo_number} Ready for Verification",
                    "{$actor->name} marked '{$wo->title}' as completed.",
                    'work_order_pending_verification',
                    ['work_order_id' => (string) $wo->id, 'wo_number' => $wo->wo_number]
                );
            }

            return $wo->fresh(['asset', 'logs']);
        });
    }

    /**
     * Supervisor/Admin verifies and closes a completed work order.
     */
    public function verifyWorkOrder(WorkOrder $wo, User $verifier, ?string $resolutionNotes = null): WorkOrder
    {
        if (!in_array($wo->status, ['pending_verification', 'in_progress', 'assigned', 'open'], true)) {
            throw new InvalidArgumentException("Work order cannot be verified from status '{$wo->status}'.");
        }

        return DB::transaction(function () use ($wo, $verifier, $resolutionNotes) {
            $fromStatus = $wo->status;

            $wo->update([
                'status'           => 'completed',
                'completed_at'     => $wo->completed_at ?? now(),
                'verified_by'      => $verifier->id,
                'verified_at'      => now(),
                'resolution_notes' => $resolutionNotes ?: $wo->resolution_notes,
            ]);

            WorkOrderLog::create([
                'work_order_id' => $wo->id,
                'user_id'       => $verifier->id,
                'action'        => 'verified',
                'from_status'   => $fromStatus,
                'to_status'     => 'completed',
                'notes'         => $resolutionNotes ?? 'Verified and closed by admin.',
            ]);

            $this->syncPostVerificationLinks($wo, $verifier);

            return $wo->fresh(['asset', 'ticket', 'logs']);
        });
    }

    /**
     * Cancel a work order and restore asset status if applicable.
     */
    public function cancelWorkOrder(WorkOrder $wo, User $actor, ?string $reason = null): WorkOrder
    {
        if ($wo->status === 'completed') {
            throw new InvalidArgumentException('Completed work order cannot be cancelled.');
        }

        return DB::transaction(function () use ($wo, $actor, $reason) {
            $fromStatus = $wo->status;
            $wo->update([
                'status'           => 'cancelled',
                'resolution_notes' => $reason ?: $wo->resolution_notes,
            ]);

            WorkOrderLog::create([
                'work_order_id' => $wo->id,
                'user_id'       => $actor->id,
                'action'        => 'cancelled',
                'from_status'   => $fromStatus,
                'to_status'     => 'cancelled',
                'notes'         => $reason ?? 'Work order cancelled.',
            ]);

            $this->restoreAssetIfClear($wo);

            return $wo->fresh(['logs']);
        });
    }

    /**
     * Restore asset status to active and auto-resolve linked ticket once work order closes.
     */
    protected function syncPostVerificationLinks(WorkOrder $wo, User $actor): void
    {
        $this->restoreAssetIfClear($wo);

        if ($wo->ticket_id) {
            $ticket = Ticket::find($wo->ticket_id);
            if ($ticket && !in_array($ticket->status, ['resolved', 'closed'], true)) {
                app(TicketService::class)->updateStatus(
                    $ticket,
                    $actor,
                    'resolved',
                    "Resolved via Work Order #{$wo->wo_number}: " . ($wo->resolution_notes ?? 'Issue fixed and verified.')
                );
            }
        }
    }

    protected function restoreAssetIfClear(WorkOrder $wo): void
    {
        if (!$wo->asset_id) {
            return;
        }

        $asset = FacilityAsset::find($wo->asset_id);
        if (!$asset || $asset->status !== 'under_maintenance') {
            return;
        }

        $hasOtherOpenBreakdown = WorkOrder::where('asset_id', $asset->id)
            ->where('id', '!=', $wo->id)
            ->where('work_type', 'breakdown')
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->exists();

        if (!$hasOtherOpenBreakdown) {
            $asset->update(['status' => 'active']);
        }
    }

    /**
     * Compute Facility Management analytics & KPIs (MTTR, spend, compliance, overdue PMs).
     */
    public function getAnalytics(?int $societyId = null): array
    {
        $assetQuery = FacilityAsset::query();
        $woQuery = WorkOrder::query();
        $pmQuery = PreventiveMaintenance::query();
        $logQuery = AssetChecklistLog::query();

        if ($societyId) {
            $assetQuery->where('society_id', $societyId);
            $woQuery->where('society_id', $societyId);
            $pmQuery->where('society_id', $societyId);
            $logQuery->where('society_id', $societyId);
        }

        $totalAssets = (clone $assetQuery)->count();
        $activeAssets = (clone $assetQuery)->where('status', 'active')->count();
        $underMaintenanceAssets = (clone $assetQuery)->where('status', 'under_maintenance')->count();
        $expiringAmcAssets = (clone $assetQuery)
            ->whereNotNull('amc_end_date')
            ->whereBetween('amc_end_date', [Carbon::today()->toDateString(), Carbon::today()->addDays(30)->toDateString()])
            ->count();

        $openWorkOrders = (clone $woQuery)->whereIn('status', ['open', 'assigned', 'in_progress'])->count();
        $pendingVerificationWorkOrders = (clone $woQuery)->where('status', 'pending_verification')->count();
        $completedWorkOrders = (clone $woQuery)->where('status', 'completed')->count();

        $thisMonthSpend = (float) (clone $woQuery)
            ->where('status', 'completed')
            ->whereMonth('completed_at', Carbon::now()->month)
            ->whereYear('completed_at', Carbon::now()->year)
            ->sum('total_cost');

        $totalSpend = (float) (clone $woQuery)->where('status', 'completed')->sum('total_cost');

        // Mean Time To Repair (MTTR) in hours across completed breakdown work orders
        $completedWithTiming = (clone $woQuery)
            ->where('status', 'completed')
            ->whereNotNull('completed_at')
            ->get(['created_at', 'started_at', 'completed_at']);

        $avgResolutionHours = 0.0;
        if ($completedWithTiming->count() > 0) {
            $totalHours = $completedWithTiming->sum(function ($wo) {
                $start = $wo->started_at ?: $wo->created_at;
                return max(0, Carbon::parse($start)->diffInMinutes(Carbon::parse($wo->completed_at)) / 60);
            });
            $avgResolutionHours = round($totalHours / $completedWithTiming->count(), 1);
        }

        $dueSoonPm = (clone $pmQuery)->where('status', 'due_soon')->count();
        $overduePm = (clone $pmQuery)->where('status', 'overdue')->count();

        $todayInspections = (clone $logQuery)->whereDate('inspected_at', Carbon::today())->count();
        $criticalInspectionsThisMonth = (clone $logQuery)
            ->where('overall_status', 'critical')
            ->whereMonth('inspected_at', Carbon::now()->month)
            ->whereYear('inspected_at', Carbon::now()->year)
            ->count();

        $topBreakdownAssets = (clone $assetQuery)
            ->withCount(['workOrders as breakdown_count' => function ($q) {
                $q->where('work_type', 'breakdown');
            }])
            ->withSum(['workOrders as total_maintenance_cost' => function ($q) {
                $q->where('status', 'completed');
            }], 'total_cost')
            ->orderByDesc('breakdown_count')
            ->take(5)
            ->get();

        // Monthly expense trend for last 6 months
        $monthlySpend = [];
        for ($i = 5; $i >= 0; $i--) {
            $monthDate = Carbon::now()->subMonths($i);
            $amount = (float) (clone $woQuery)
                ->where('status', 'completed')
                ->whereMonth('completed_at', $monthDate->month)
                ->whereYear('completed_at', $monthDate->year)
                ->sum('total_cost');

            $monthlySpend[] = [
                'label'  => $monthDate->format('M Y'),
                'amount' => round($amount, 2),
            ];
        }

        // Work Orders by status for Donut Chart
        $workOrdersByStatus = [
            'Open'                 => (clone $woQuery)->where('status', 'open')->count(),
            'Assigned'             => (clone $woQuery)->where('status', 'assigned')->count(),
            'In Progress'          => (clone $woQuery)->where('status', 'in_progress')->count(),
            'Pending Verification' => $pendingVerificationWorkOrders,
            'Completed'            => $completedWorkOrders,
        ];

        // Assets by category for Bar/Pie Chart
        $assetsByCategoryRaw = (clone $assetQuery)
            ->select('category', DB::raw('COUNT(*) as total'))
            ->groupBy('category')
            ->get();
        $assetsByCategory = [];
        foreach ($assetsByCategoryRaw as $row) {
            $assetsByCategory[] = [
                'label' => FacilityAsset::CATEGORIES[$row->category] ?? ucfirst($row->category),
                'count' => (int) $row->total,
            ];
        }

        // Inspection health breakdown (last 30 days)
        $inspectionHealth = [
            'OK'               => (clone $logQuery)->where('inspected_at', '>=', Carbon::now()->subDays(30))->where('overall_status', 'ok')->count(),
            'Attention Needed' => (clone $logQuery)->where('inspected_at', '>=', Carbon::now()->subDays(30))->where('overall_status', 'attention_needed')->count(),
            'Critical'         => (clone $logQuery)->where('inspected_at', '>=', Carbon::now()->subDays(30))->where('overall_status', 'critical')->count(),
        ];

        return [
            'total_assets'                 => $totalAssets,
            'active_assets'                => $activeAssets,
            'under_maintenance_assets'     => $underMaintenanceAssets,
            'expiring_amc_assets'          => $expiringAmcAssets,
            'open_work_orders'             => $openWorkOrders,
            'pending_verification_wos'     => $pendingVerificationWorkOrders,
            'completed_work_orders'        => $completedWorkOrders,
            'this_month_spend'             => round($thisMonthSpend, 2),
            'total_spend'                  => round($totalSpend, 2),
            'avg_resolution_hours'         => $avgResolutionHours,
            'due_soon_pm'                  => $dueSoonPm,
            'overdue_pm'                   => $overduePm,
            'today_inspections'            => $todayInspections,
            'critical_inspections_month'   => $criticalInspectionsThisMonth,
            'top_breakdown_assets'         => $topBreakdownAssets,
            'monthly_spend'                => $monthlySpend,
            'work_orders_by_status'        => $workOrdersByStatus,
            'assets_by_category'           => $assetsByCategory,
            'inspection_health'            => $inspectionHealth,
        ];
    }
}
