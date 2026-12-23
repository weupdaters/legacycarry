<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PruneIdempotencyKeys extends Command
{
    protected $signature = 'facility:prune-idempotency-keys';

    protected $description = 'Delete expired API idempotency key records.';

    public function handle(): int
    {
        if (!Schema::hasTable('api_idempotency_keys')) {
            $this->info('api_idempotency_keys table does not exist yet.');
            return self::SUCCESS;
        }

        $deleted = DB::table('api_idempotency_keys')
            ->where('expires_at', '<', now())
            ->delete();

        $this->info("Pruned {$deleted} expired idempotency key record(s).");

        return self::SUCCESS;
    }
}
