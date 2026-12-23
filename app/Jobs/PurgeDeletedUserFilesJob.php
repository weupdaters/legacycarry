<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class PurgeDeletedUserFilesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @param  array<int, string|null>  $candidatePaths
     */
    public function __construct(
        public int $userId,
        public array $candidatePaths
    ) {
    }

    public function handle(): void
    {
        $disk = Storage::disk('public');

        foreach (array_unique($this->candidatePaths) as $rawPath) {
            $path = $this->normalizeStoragePath($rawPath);
            if ($path === null) {
                continue;
            }

            if ($this->isPathStillReferenced($path)) {
                Log::info('PurgeDeletedUserFilesJob skipped shared/referenced file.', [
                    'user_id' => $this->userId,
                    'path'    => $path,
                ]);
                continue;
            }

            try {
                if ($disk->exists($path)) {
                    $disk->delete($path);
                }
            } catch (\Throwable $e) {
                Log::warning('PurgeDeletedUserFilesJob failed to delete file.', [
                    'user_id' => $this->userId,
                    'path'    => $path,
                    'error'   => $e->getMessage(),
                ]);
            }
        }
    }

    protected function normalizeStoragePath(?string $raw): ?string
    {
        if (!$raw) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        // Convert full app storage URLs to relative disk paths when applicable
        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
            $pos = strpos($trimmed, '/storage/');
            if ($pos === false) {
                return null;
            }
            $trimmed = substr($trimmed, $pos + strlen('/storage/'));
        }

        $clean = ltrim(str_replace('\\', '/', $trimmed), '/');
        if ($clean === '' || str_contains($clean, '..')) {
            return null;
        }

        // Defense in depth: never allow account deletion jobs to remove facility or ticket audit evidence
        foreach (['facility/', 'tickets/'] as $protectedPrefix) {
            if (str_starts_with($clean, $protectedPrefix)) {
                Log::warning('PurgeDeletedUserFilesJob refused to delete protected audit path.', [
                    'user_id' => $this->userId,
                    'path'    => $clean,
                ]);
                return null;
            }
        }

        return $clean;
    }

    protected function isPathStillReferenced(string $path): bool
    {
        $checks = [
            ['table' => 'users',                'column' => 'avatar',        'exclude_user_id' => true],
            ['table' => 'user_documents',       'column' => 'file_path',     'exclude_user_id' => false],
            ['table' => 'employees',            'column' => 'id_proof_path', 'exclude_user_id' => false],
            ['table' => 'employees',            'column' => 'selfie_path',   'exclude_user_id' => false],
            ['table' => 'facility_assets',      'column' => 'photo_path',    'exclude_user_id' => false],
            ['table' => 'facility_assets',      'column' => 'invoice_path',  'exclude_user_id' => false],
            ['table' => 'asset_checklist_logs', 'column' => 'photo_path',    'exclude_user_id' => false],
            ['table' => 'work_orders',          'column' => 'before_photo',  'exclude_user_id' => false],
            ['table' => 'work_orders',          'column' => 'after_photo',   'exclude_user_id' => false],
            ['table' => 'tickets',              'column' => 'attachment',    'exclude_user_id' => false],
            ['table' => 'ticket_replies',       'column' => 'attachment',    'exclude_user_id' => false],
        ];

        foreach ($checks as $check) {
            if (!Schema::hasTable($check['table']) || !Schema::hasColumn($check['table'], $check['column'])) {
                continue;
            }

            $q = DB::table($check['table'])->where($check['column'], $path);
            if ($check['exclude_user_id']) {
                $q->where('id', '!=', $this->userId);
            }

            if ($q->exists()) {
                return true;
            }
        }

        return false;
    }
}
