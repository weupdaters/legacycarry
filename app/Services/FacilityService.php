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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;

class FacilityService
{
    public const MAX_COST = 9999999999.99; // Matches SQL DECIMAL(12,2) column precision
    public const ELIGIBLE_STAFF_ROLES = ['labor', 'employee', 'guard', 'resident', 'super_admin'];

    public function __construct(protected QrCodeService $qrService)
    {
    }

    /**
     * Resolve effective society ID for any user (super_admin may filter/choose any society).
     * Includes flat-linked Employee fallback for labor accounts.
     */
    public static function resolveSocietyId(User $user, ?int $requestedSocietyId = null): ?int
    {
        if ($user->role === 'super_admin') {
            return $requestedSocietyId ?: AmenityBookingService::getUserSocietyId($user);
        }

        $sid = AmenityBookingService::getUserSocietyId($user);
        if ($sid) {
            return $sid;
        }

        if (Schema::hasTable('employees') && Schema::hasTable('flats')) {
            $flatSocietyId = $user->employee()->with('flat')->first()?->flat?->society_id;
            if ($flatSocietyId) {
                return (int) $flatSocietyId;
            }
        }

        return null;
    }

    /**
     * Verify whether a user belongs to the given society (super_admin is allowed across societies).
     */
    public static function userBelongsToSociety(User $user, int $societyId): bool
    {
        if ($user->role === 'super_admin') {
            return true;
        }

        if ((int) ($user->user_society_id ?? 0) === $societyId) {
            return true;
        }

        if (Schema::hasTable('user_details') && (int) ($user->details()->value('society_id') ?? 0) === $societyId) {
            return true;
        }

        if (Schema::hasTable('resident_assignments') && $user->residentAssignment()->where('society_id', $societyId)->exists()) {
            return true;
        }

        if (Schema::hasTable('employees') && Schema::hasTable('flats')) {
            if ($user->employee()->whereHas('flat', fn ($fq) => $fq->where('society_id', $societyId))->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check whether a user is an active, non-deleted, eligible staff/admin assignee inside the society.
     */
    public static function isEligibleAssignee(?User $user, int $societyId): bool
    {
        if (!$user || !$user->is_active || !empty($user->deleted_at)) {
            return false;
        }

        if (!in_array($user->role, self::ELIGIBLE_STAFF_ROLES, true)) {
            return false;
        }

        return self::userBelongsToSociety($user, $societyId);
    }

    /**
     * Strictly verify society ownership & parent-child consistency across building, location, and asset IDs.
     *
     * @return array{building_id: ?int, location_id: ?int, asset_id: ?int, asset: ?FacilityAsset}
     */
    public static function validateHierarchy(int $societyId, ?int $buildingId, ?int $locationId, ?int $assetId): array
    {
        $building = null;
        if ($buildingId !== null) {
            $building = \App\Models\FacilityBuilding::find($buildingId);
            if (!$building || (int) $building->society_id !== $societyId) {
                throw new InvalidArgumentException('Selected building does not belong to your society.');
            }
        }

        $location = null;
        if ($locationId !== null) {
            $location = \App\Models\FacilityLocation::find($locationId);
            if (!$location || (int) $location->society_id !== $societyId) {
                throw new InvalidArgumentException('Selected location does not belong to your society.');
            }
            if ($building && (int) $location->building_id !== (int) $building->id) {
                throw new InvalidArgumentException('Selected location does not belong to the chosen building.');
            }
        }

        $asset = null;
        if ($assetId !== null) {
            $asset = FacilityAsset::find($assetId);
            if (!$asset || (int) $asset->society_id !== $societyId) {
                throw new InvalidArgumentException('Selected asset does not belong to your society.');
            }
            if ($building && $asset->building_id && (int) $asset->building_id !== (int) $building->id) {
                throw new InvalidArgumentException('Selected asset does not belong to the chosen building.');
            }
            if ($location && $asset->location_id && (int) $asset->location_id !== (int) $location->id) {
                throw new InvalidArgumentException('Selected asset does not belong to the chosen location.');
            }
        }

        return [
            'building_id' => $buildingId ?? $location?->building_id ?? $asset?->building_id,
            'location_id' => $locationId ?? $asset?->location_id,
            'asset_id'    => $assetId,
            'asset'       => $asset,
        ];
    }

    public static function detectSource(): string
    {
        if (app()->runningInConsole() && !app()->runningUnitTests()) {
            return 'system_cli';
        }

        $req = request();
        if (!$req) {
            return 'system_cli';
        }

        if ($req->is('api/*')) {
            return 'mobile_api';
        }
        if ($req->is('residents/*') || $req->is('member/*')) {
            return 'web_member';
        }
        if ($req->is('admin/*')) {
            return 'web_admin';
        }

        return 'web';
    }

    public static function buildAuditMetadata(array $extra = []): array
    {
        $req = request();
        $base = [];
        if ($req && (!app()->runningInConsole() || app()->runningUnitTests())) {
            $base['ip'] = $req->ip();
            $device = $req->header('X-Device-Type');
            if ($device) {
                $base['device_type'] = Str::limit((string) $device, 80, '');
            }
            $idemKey = $req->header('Idempotency-Key');
            if ($idemKey) {
                $base['idempotency_key'] = Str::limit((string) $idemKey, 128, '');
            }
        }

        return array_filter(array_merge($base, $extra), fn ($v) => $v !== null);
    }

    protected function actorHasAnyPermission(User $actor, array $codes): bool
    {
        if ($actor->role === 'super_admin') {
            return true;
        }

        if (Auth::check() && (int) Auth::id() === (int) $actor->id && function_exists('has_permission')) {
            foreach ($codes as $code) {
                if (has_permission($code)) {
                    return true;
                }
            }
            return false;
        }

        $userCodes = $actor->permissionCodes();
        foreach ($codes as $code) {
            if (in_array($code, $userCodes, true)) {
                return true;
            }
        }

        return false;
    }

    protected function assertCanExecuteWorkOrder(WorkOrder $wo, User $actor): void
    {
        if ($this->actorHasAnyPermission($actor, ['work_order_edit', 'work_order_verify'])) {
            return;
        }

        if ($wo->assigned_to !== null && (int) $wo->assigned_to !== (int) $actor->id) {
            throw new AuthorizationException('This work order is assigned to another technician.');
        }
    }

    protected function assertValidCost(mixed $raw, string $fieldLabel): float
    {
        if ($raw === null || $raw === '') {
            return 0.0;
        }
        if (!is_numeric($raw)) {
            throw new InvalidArgumentException("{$fieldLabel} must be a valid number.");
        }
        $val = (float) $raw;
        if (!is_finite($val) || $val < 0 || $val > self::MAX_COST) {
            throw new InvalidArgumentException("{$fieldLabel} must be between 0 and " . self::MAX_COST . '.');
        }

        return round($val, 2);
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
        if (!$this->qrService->isValidTokenOrCode($token)) {
            return null;
        }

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

        if (!$checklist->is_active) {
            throw new InvalidArgumentException('This checklist template is currently inactive.');
        }

        if ($checklist->asset_id !== null && (int) $checklist->asset_id !== (int) $asset->id) {
            throw new InvalidArgumentException('Checklist is not applicable to this asset.');
        }

        if ($checklist->asset_id === null && !empty($checklist->category) && $checklist->category !== $asset->category) {
            throw new InvalidArgumentException('Checklist category does not match this asset.');
        }

        if (isset($data['latitude']) && $data['latitude'] !== null && $data['latitude'] !== '') {
            if (!is_numeric($data['latitude']) || (float) $data['latitude'] < -90 || (float) $data['latitude'] > 90) {
                throw new InvalidArgumentException('Latitude must be between -90 and 90.');
            }
        }
        if (isset($data['longitude']) && $data['longitude'] !== null && $data['longitude'] !== '') {
            if (!is_numeric($data['longitude']) || (float) $data['longitude'] < -180 || (float) $data['longitude'] > 180) {
                throw new InvalidArgumentException('Longitude must be between -180 and 180.');
            }
        }

        if ($checklist->requires_qr_scan && empty($data['qr_scanned'])) {
            throw new InvalidArgumentException('QR code scan is required before submitting this checklist.');
        }

        $photoPath = null;
        if ($photo instanceof UploadedFile) {
            $photoPath = $photo->store('facility/checklists', 'public');
        }

        if ($checklist->requires_photo && !$photoPath) {
            throw new InvalidArgumentException('Live inspection photo is required for this checklist.');
        }

        $responses = $data['responses'] ?? [];
        if (is_string($responses)) {
            $decoded = json_decode($responses, true);
            if (!is_array($decoded)) {
                throw new InvalidArgumentException('Checklist responses must be a valid JSON object.');
            }
            $responses = $decoded;
        }
        if (!is_array($responses)) {
            throw new InvalidArgumentException('Checklist responses must be an array/object.');
        }

        // Validate required checklist items and server-side item types/bounds
        foreach (($checklist->items ?? []) as $item) {
            $key = $item['key'] ?? null;
            if (!$key) {
                continue;
            }
            $label = $item['label'] ?? $key;
            $hasVal = array_key_exists($key, $responses) && $responses[$key] !== '' && $responses[$key] !== null;

            if (!empty($item['required']) && !$hasVal) {
                throw new InvalidArgumentException("Checklist item '{$label}' is required.");
            }
            if (!$hasVal) {
                continue;
            }

            $val = $responses[$key];
            $type = $item['type'] ?? 'text';
            if ($type === 'boolean') {
                $allowed = ['yes', 'no', 'true', 'false', '1', '0', 1, 0, true, false];
                $normalized = is_string($val) ? strtolower(trim($val)) : $val;
                if (!in_array($normalized, $allowed, true)) {
                    throw new InvalidArgumentException("Checklist item '{$label}' must be a boolean/yes/no value.");
                }
            } elseif ($type === 'number') {
                if (!is_numeric($val)) {
                    throw new InvalidArgumentException("Checklist item '{$label}' must be a numeric reading.");
                }
                $num = (float) $val;
                if (isset($item['min']) && is_numeric($item['min']) && $num < (float) $item['min']) {
                    throw new InvalidArgumentException("Checklist item '{$label}' must be at least {$item['min']}.");
                }
                if (isset($item['max']) && is_numeric($item['max']) && $num > (float) $item['max']) {
                    throw new InvalidArgumentException("Checklist item '{$label}' cannot exceed {$item['max']}.");
                }
            } elseif ($type === 'select' && !empty($item['options']) && is_array($item['options'])) {
                if (!in_array((string) $val, array_map('strval', $item['options']), true)) {
                    throw new InvalidArgumentException("Checklist item '{$label}' has an invalid option value.");
                }
            } elseif (is_string($val) && strlen($val) > 1000) {
                throw new InvalidArgumentException("Checklist item '{$label}' exceeds maximum length.");
            }
        }

        return DB::transaction(function () use ($asset, $checklist, $inspector, $data, $responses, $photoPath) {
            $overallStatus = $data['overall_status'] ?? 'ok';

            $logPayload = [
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
            ];
            if (Schema::hasColumn('asset_checklist_logs', 'actor_role')) {
                $logPayload['actor_role'] = $inspector->role;
                $logPayload['source'] = self::detectSource();
                $logPayload['metadata'] = self::buildAuditMetadata(['overall_status' => $overallStatus]);
            }

            $log = AssetChecklistLog::create($logPayload);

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
                    [
                        'screen'           => 'facility_asset_logs',
                        'asset_id'         => (string) $asset->id,
                        'checklist_log_id' => (string) $log->id,
                        'click_action'     => 'FLUTTER_NOTIFICATION_CLICK',
                    ]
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
            $lockedPm = PreventiveMaintenance::with('asset')->where('id', $pm->id)->lockForUpdate()->firstOrFail();

            if (!empty($data['service_date'])) {
                try {
                    $serviceDate = Carbon::parse($data['service_date'])->startOfDay();
                } catch (\Throwable) {
                    throw new InvalidArgumentException('Invalid service_date format. Use YYYY-MM-DD.');
                }
            } else {
                $serviceDate = Carbon::today();
            }

            $nextDueDate = $serviceDate->copy()->addDays(max(1, (int) $lockedPm->frequency_days));

            // Optionally log an archived completed WorkOrder record for cost & audit trail
            if (!empty($data['log_work_order']) || (isset($data['actual_cost']) && $data['actual_cost'] !== '' && $data['actual_cost'] !== null)) {
                $cost = isset($data['actual_cost']) && $data['actual_cost'] !== '' && $data['actual_cost'] !== null
                    ? $this->assertValidCost($data['actual_cost'], 'Actual cost')
                    : $this->assertValidCost($lockedPm->estimated_cost ?? 0, 'Estimated cost');

                $wo = $this->createWorkOrder($actor, [
                    'society_id'                => $lockedPm->society_id,
                    'asset_id'                  => $lockedPm->asset_id,
                    'building_id'               => $lockedPm->asset?->building_id,
                    'location_id'               => $lockedPm->asset?->location_id,
                    'preventive_maintenance_id' => $lockedPm->id,
                    'assigned_to'               => $lockedPm->assigned_to,
                    'vendor_name'               => $lockedPm->vendor_name,
                    'vendor_phone'              => $lockedPm->vendor_phone,
                    'title'                     => "PM Service: {$lockedPm->title}",
                    'description'               => $data['notes'] ?? $lockedPm->description ?? 'Scheduled preventive maintenance completed.',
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

                $this->recordWorkOrderLog($wo, $actor, 'verified', 'open', 'completed', $data['notes'] ?? 'PM service logged as completed.', [
                    'financial_after' => ['labor_cost' => $cost, 'parts_cost' => 0.0, 'total_cost' => $cost],
                ]);
            }

            $lockedPm->update([
                'last_service_date' => $serviceDate->toDateString(),
                'next_due_date'     => $nextDueDate->toDateString(),
                'status'            => 'scheduled',
                'last_reminded_at'  => null,
            ]);

            return $lockedPm->fresh(['asset', 'assignee']);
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

    public function recordWorkOrderLog(
        WorkOrder $wo,
        User $actor,
        string $action,
        ?string $fromStatus,
        ?string $toStatus,
        ?string $notes = null,
        array $meta = []
    ): WorkOrderLog {
        $payload = [
            'work_order_id' => $wo->id,
            'user_id'       => $actor->id,
            'action'        => $action,
            'from_status'   => $fromStatus,
            'to_status'     => $toStatus,
            'notes'         => $notes,
        ];

        if (Schema::hasColumn('work_order_logs', 'society_id')) {
            $payload['society_id'] = $wo->society_id;
            $payload['actor_role'] = $actor->role;
            $payload['source'] = self::detectSource();
            $payload['metadata'] = self::buildAuditMetadata($meta);
        }

        return WorkOrderLog::create($payload);
    }

    /**
     * Create a new Work Order and optionally assign immediately.
     */
    public function createWorkOrder(User $actor, array $data, ?UploadedFile $beforePhoto = null): WorkOrder
    {
        return DB::transaction(function () use ($actor, $data, $beforePhoto) {
            $societyId = $actor->role === 'super_admin'
                ? (!empty($data['society_id']) ? (int) $data['society_id'] : self::resolveSocietyId($actor))
                : self::resolveSocietyId($actor);

            if (!$societyId) {
                throw new InvalidArgumentException('Society is required to create a work order.');
            }

            $hierarchy = self::validateHierarchy(
                $societyId,
                !empty($data['building_id']) ? (int) $data['building_id'] : null,
                !empty($data['location_id']) ? (int) $data['location_id'] : null,
                !empty($data['asset_id']) ? (int) $data['asset_id'] : null
            );
            $asset = $hierarchy['asset'];

            if (!empty($data['ticket_id'])) {
                $ticket = Ticket::find($data['ticket_id']);
                if (!$ticket || (int) $ticket->society_id !== $societyId) {
                    throw new InvalidArgumentException('Linked ticket does not belong to this society.');
                }
            }
            if (!empty($data['checklist_log_id'])) {
                $chkLog = AssetChecklistLog::find($data['checklist_log_id']);
                if (!$chkLog || (int) $chkLog->society_id !== $societyId) {
                    throw new InvalidArgumentException('Linked checklist log does not belong to this society.');
                }
            }
            if (!empty($data['preventive_maintenance_id'])) {
                $pmRec = PreventiveMaintenance::find($data['preventive_maintenance_id']);
                if (!$pmRec || (int) $pmRec->society_id !== $societyId) {
                    throw new InvalidArgumentException('Linked preventive maintenance schedule does not belong to this society.');
                }
            }

            $assignedUser = null;
            if (!empty($data['assigned_to'])) {
                $requestedAssigneeId = (int) $data['assigned_to'];
                if ($requestedAssigneeId !== (int) $actor->id && !$this->actorHasAnyPermission($actor, ['work_order_assign', 'work_order_edit'])) {
                    throw new AuthorizationException('You do not have permission to assign work orders to other staff.');
                }
                $assignedUser = User::find($requestedAssigneeId);
                if (!self::isEligibleAssignee($assignedUser, $societyId)) {
                    throw new InvalidArgumentException('Selected assignee must be an active staff or admin member of this society.');
                }
            }

            $beforePhotoPath = null;
            if ($beforePhoto instanceof UploadedFile) {
                $beforePhotoPath = $beforePhoto->store('facility/work-orders', 'public');
            }

            $initialStatus = $assignedUser || !empty($data['vendor_name']) ? 'assigned' : 'open';

            $wo = WorkOrder::create([
                'wo_number'                 => $this->generateWorkOrderNumber(),
                'society_id'                => $societyId,
                'asset_id'                  => $hierarchy['asset_id'],
                'building_id'               => $hierarchy['building_id'],
                'location_id'               => $hierarchy['location_id'],
                'ticket_id'                 => $data['ticket_id'] ?? null,
                'checklist_log_id'          => $data['checklist_log_id'] ?? null,
                'preventive_maintenance_id' => $data['preventive_maintenance_id'] ?? null,
                'created_by'                => $actor->id,
                'assigned_to'               => $assignedUser?->id,
                'vendor_name'               => $data['vendor_name'] ?? null,
                'vendor_phone'              => $data['vendor_phone'] ?? null,
                'title'                     => $data['title'],
                'description'               => $data['description'] ?? null,
                'priority'                  => $data['priority'] ?? 'medium',
                'work_type'                 => $data['work_type'] ?? 'breakdown',
                'status'                    => $initialStatus,
                'before_photo'              => $beforePhotoPath,
            ] + (\Illuminate\Support\Facades\Schema::hasColumn('work_orders', 'is_payable') ? [
                'is_payable'    => !empty($data['is_payable']),
                'payout_amount' => !empty($data['is_payable']) && isset($data['payout_amount']) ? round((float) $data['payout_amount'], 2) : null,
            ] : []));

            if ($asset && ($data['work_type'] ?? 'breakdown') === 'breakdown' && $asset->status === 'active') {
                $asset->update(['status' => 'under_maintenance']);
            }

            $this->recordWorkOrderLog($wo, $actor, 'created', null, $initialStatus, 'Work order created.', [
                'assigned_to' => $assignedUser?->id,
                'priority'    => $wo->priority,
                'work_type'   => $wo->work_type,
            ]);

            SocietyNotificationService::notifyAdmins(
                $societyId,
                "Work Order #{$wo->wo_number}",
                "{$wo->title} ({$wo->priority} priority)",
                'work_order_created',
                [
                    'screen'        => 'facility_work_order_detail',
                    'work_order_id' => (string) $wo->id,
                    'wo_number'     => $wo->wo_number,
                    'click_action'  => 'FLUTTER_NOTIFICATION_CLICK',
                ]
            );

            if ($assignedUser) {
                SocietyNotificationService::notifyUser(
                    $assignedUser,
                    "Assigned Work Order #{$wo->wo_number}",
                    "You have been assigned: {$wo->title}",
                    'work_order_assigned',
                    [
                        'screen'        => 'facility_work_order_detail',
                        'work_order_id' => (string) $wo->id,
                        'wo_number'     => $wo->wo_number,
                        'click_action'  => 'FLUTTER_NOTIFICATION_CLICK',
                    ]
                );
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
        return DB::transaction(function () use ($wo, $actor, $assignedTo, $vendorName, $vendorPhone, $notes) {
            $locked = WorkOrder::where('id', $wo->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, ['completed', 'cancelled'], true)) {
                throw new InvalidArgumentException('Cannot reassign a completed or cancelled work order.');
            }

            $assignee = null;
            if ($assignedTo) {
                $assignee = User::find($assignedTo);
                if (!self::isEligibleAssignee($assignee, (int) $locked->society_id)) {
                    throw new InvalidArgumentException('Selected assignee must be an active staff or admin member of this society.');
                }
            }

            $fromStatus = $locked->status;
            $prevAssignee = $locked->assigned_to;
            $toStatus = $locked->status === 'open' ? 'assigned' : $locked->status;

            $locked->update([
                'assigned_to'  => $assignee?->id,
                'vendor_name'  => $vendorName,
                'vendor_phone' => $vendorPhone,
                'status'       => $toStatus,
            ]);

            $this->recordWorkOrderLog(
                $locked,
                $actor,
                'assigned',
                $fromStatus,
                $toStatus,
                $notes ?: ('Assigned to ' . ($assignee ? $assignee->name : ($vendorName ?? 'staff'))),
                [
                    'previous_assigned_to' => $prevAssignee,
                    'new_assigned_to'      => $assignee?->id,
                    'vendor_name'          => $vendorName,
                ]
            );

            if ($assignee) {
                SocietyNotificationService::notifyUser(
                    $assignee,
                    "Assigned Work Order #{$locked->wo_number}",
                    "Please attend: {$locked->title}",
                    'work_order_assigned',
                    [
                        'screen'        => 'facility_work_order_detail',
                        'work_order_id' => (string) $locked->id,
                        'wo_number'     => $locked->wo_number,
                        'click_action'  => 'FLUTTER_NOTIFICATION_CLICK',
                    ]
                );
            }

            return $locked->fresh(['assignee', 'logs']);
        });
    }

    /**
     * Staff starts work on an assigned/open work order.
     */
    public function startWorkOrder(WorkOrder $wo, User $actor, ?UploadedFile $beforePhoto = null, ?string $notes = null): WorkOrder
    {
        return DB::transaction(function () use ($wo, $actor, $beforePhoto, $notes) {
            $locked = WorkOrder::where('id', $wo->id)->lockForUpdate()->firstOrFail();

            $this->assertCanExecuteWorkOrder($locked, $actor);

            if (!in_array($locked->status, ['open', 'assigned'], true)) {
                throw new InvalidArgumentException("Work order cannot be started from status '{$locked->status}'.");
            }

            $fromStatus = $locked->status;
            $update = [
                'status'      => 'in_progress',
                'started_at'  => $locked->started_at ?? now(),
                'assigned_to' => $locked->assigned_to ?? $actor->id,
            ];

            if ($beforePhoto instanceof UploadedFile) {
                $update['before_photo'] = $beforePhoto->store('facility/work-orders', 'public');
            }

            $locked->update($update);

            $this->recordWorkOrderLog($locked, $actor, 'started', $fromStatus, 'in_progress', $notes ?? 'Work started by technician.');

            return $locked->fresh(['logs']);
        });
    }

    /**
     * Staff marks a work order complete with spare parts & strictly server-computed cost breakdown.
     */
    public function completeWorkOrder(WorkOrder $wo, User $actor, array $data, ?UploadedFile $afterPhoto = null): WorkOrder
    {
        return DB::transaction(function () use ($wo, $actor, $data, $afterPhoto) {
            $locked = WorkOrder::where('id', $wo->id)->lockForUpdate()->firstOrFail();

            $this->assertCanExecuteWorkOrder($locked, $actor);

            // Prevent duplicate completion from pending_verification, completed, or cancelled
            if (!in_array($locked->status, ['open', 'assigned', 'in_progress'], true)) {
                throw new InvalidArgumentException("Work order cannot be completed from status '{$locked->status}'.");
            }

            $fromStatus = $locked->status;
            $financialBefore = [
                'labor_cost' => (float) $locked->labor_cost,
                'parts_cost' => (float) $locked->parts_cost,
                'total_cost' => (float) $locked->total_cost,
            ];

            $parts = $data['spare_parts_used'] ?? [];
            if (is_string($parts)) {
                $decoded = json_decode($parts, true);
                if (!is_array($decoded)) {
                    throw new InvalidArgumentException('spare_parts_used must be a valid JSON array.');
                }
                $parts = $decoded;
            }
            if (!is_array($parts)) {
                throw new InvalidArgumentException('spare_parts_used must be an array.');
            }

            $normalizedParts = [];
            $partsCost = 0.0;
            foreach ($parts as $part) {
                if (!is_array($part) || empty(trim((string) ($part['name'] ?? '')))) {
                    continue;
                }
                $name = Str::limit(trim((string) $part['name']), 150, '');
                $qtyRaw = $part['qty'] ?? 1;
                if (!is_numeric($qtyRaw) || (float) $qtyRaw <= 0 || (float) $qtyRaw > 100000) {
                    throw new InvalidArgumentException("Quantity for spare part '{$name}' must be greater than 0 and at most 100000.");
                }
                $qty = round((float) $qtyRaw, 2);
                $unitCost = $this->assertValidCost($part['unit_cost'] ?? 0, "Unit cost for '{$name}'");
                $lineTotal = round($qty * $unitCost, 2);
                $partsCost = round($partsCost + $lineTotal, 2);

                if ($partsCost > self::MAX_COST) {
                    throw new InvalidArgumentException('Total spare parts cost exceeds maximum allowed limit.');
                }

                $normalizedParts[] = [
                    'name'       => $name,
                    'qty'        => $qty,
                    'unit_cost'  => $unitCost,
                    'line_total' => $lineTotal,
                ];
            }

            if (empty($normalizedParts) && isset($data['parts_cost']) && $data['parts_cost'] !== '' && $data['parts_cost'] !== null) {
                $partsCost = $this->assertValidCost($data['parts_cost'], 'Parts cost');
            }

            $laborCost = $this->assertValidCost($data['labor_cost'] ?? 0, 'Labor cost');
            $totalCost = round($laborCost + $partsCost, 2);
            if ($totalCost > self::MAX_COST) {
                throw new InvalidArgumentException('Total work order cost exceeds maximum allowed limit.');
            }

            $afterPhotoPath = $locked->after_photo;
            if ($afterPhoto instanceof UploadedFile) {
                $afterPhotoPath = $afterPhoto->store('facility/work-orders', 'public');
            }

            $autoVerify = !empty($data['auto_verify']) && $this->actorHasAnyPermission($actor, ['work_order_verify', 'work_order_edit']);
            $nextStatus = $autoVerify ? 'completed' : 'pending_verification';

            $locked->update([
                'status'           => $nextStatus,
                'after_photo'      => $afterPhotoPath,
                'spare_parts_used' => $normalizedParts ?: null,
                'labor_cost'       => $laborCost,
                'parts_cost'       => $partsCost,
                'total_cost'       => $totalCost,
                'started_at'       => $locked->started_at ?? now(),
                'completed_at'     => now(),
                'verified_by'      => $autoVerify ? $actor->id : null,
                'verified_at'      => $autoVerify ? now() : null,
                'resolution_notes' => $data['resolution_notes'] ?? $locked->resolution_notes,
            ]);

            $this->recordWorkOrderLog(
                $locked,
                $actor,
                $autoVerify ? 'verified' : 'completed',
                $fromStatus,
                $nextStatus,
                $data['resolution_notes'] ?? 'Work marked completed.',
                [
                    'financial_before' => $financialBefore,
                    'financial_after'  => [
                        'labor_cost' => $laborCost,
                        'parts_cost' => $partsCost,
                        'total_cost' => $totalCost,
                    ],
                ]
            );

            if ($autoVerify) {
                $this->syncPostVerificationLinks($locked, $actor);
            } else {
                SocietyNotificationService::notifyAdmins(
                    $locked->society_id,
                    "Work Order #{$locked->wo_number} Ready for Verification",
                    "{$actor->name} marked '{$locked->title}' as completed.",
                    'work_order_pending_verification',
                    [
                        'screen'        => 'facility_work_order_verify',
                        'work_order_id' => (string) $locked->id,
                        'wo_number'     => $locked->wo_number,
                        'click_action'  => 'FLUTTER_NOTIFICATION_CLICK',
                    ]
                );
            }

            return $locked->fresh(['asset', 'logs']);
        });
    }

    /**
     * Supervisor/Admin verifies and closes a completed work order.
     */
    public function verifyWorkOrder(WorkOrder $wo, User $verifier, ?string $resolutionNotes = null): WorkOrder
    {
        return DB::transaction(function () use ($wo, $verifier, $resolutionNotes) {
            $locked = WorkOrder::where('id', $wo->id)->lockForUpdate()->firstOrFail();

            if (!in_array($locked->status, ['pending_verification', 'in_progress', 'assigned', 'open'], true)) {
                throw new InvalidArgumentException("Work order cannot be verified from status '{$locked->status}'.");
            }

            $fromStatus = $locked->status;

            $locked->update([
                'status'           => 'completed',
                'completed_at'     => $locked->completed_at ?? now(),
                'verified_by'      => $verifier->id,
                'verified_at'      => now(),
                'resolution_notes' => $resolutionNotes ?: $locked->resolution_notes,
            ]);

            $this->recordWorkOrderLog(
                $locked,
                $verifier,
                'verified',
                $fromStatus,
                'completed',
                $resolutionNotes ?? 'Verified and closed by admin.',
                [
                    'verified_total_cost' => (float) $locked->total_cost,
                ]
            );

            $this->syncPostVerificationLinks($locked, $verifier);

            return $locked->fresh(['asset', 'ticket', 'logs']);
        });
    }

    /**
     * Cancel a work order and restore asset status if applicable.
     */
    public function cancelWorkOrder(WorkOrder $wo, User $actor, ?string $reason = null): WorkOrder
    {
        return DB::transaction(function () use ($wo, $actor, $reason) {
            $locked = WorkOrder::where('id', $wo->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'completed') {
                throw new InvalidArgumentException('Completed work order cannot be cancelled.');
            }
            if ($locked->status === 'cancelled') {
                throw new InvalidArgumentException('Work order is already cancelled.');
            }

            $fromStatus = $locked->status;
            $locked->update([
                'status'           => 'cancelled',
                'resolution_notes' => $reason ?: $locked->resolution_notes,
            ]);

            $this->recordWorkOrderLog($locked, $actor, 'cancelled', $fromStatus, 'cancelled', $reason ?? 'Work order cancelled.');

            $this->restoreAssetIfClear($locked);

            return $locked->fresh(['logs']);
        });
    }

    /**
     * Restore asset status to active and auto-resolve linked ticket once work order closes.
     */
    protected function syncPostVerificationLinks(WorkOrder $wo, User $actor): void
    {
        $this->restoreAssetIfClear($wo);

        if ($wo->is_payable && (float) $wo->payout_amount > 0 && $wo->assigned_to && !$wo->payout_payment_id) {
            $payment = \App\Models\Payment::create([
                'payer_id'          => $actor->id,
                'payee_id'          => $wo->assigned_to,
                'amount'            => (float) $wo->payout_amount,
                'currency'          => 'INR',
                'payment_method'    => 'wallet',
                'payment_type'      => 'final',
                'target_account'    => 'employee_wallet',
                'payment_reference' => 'WO-PAY-' . $wo->wo_number,
                'status'            => 'success',
                'paid_at'           => now(),
                'notes'             => "Work Order #{$wo->wo_number} approved payout",
            ]);
            $wo->update(['payout_payment_id' => $payment->id]);
        }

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
