<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive, backward-compatible Phase 0 security hardening migration.
 *
 * Safe to run BEFORE deploying updated PHP application code because:
 * - Only creates a new table (`api_idempotency_keys`).
 * - Only adds nullable columns and non-breaking indexes to existing tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('api_idempotency_keys')) {
            Schema::create('api_idempotency_keys', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->string('idempotency_key', 128);
                $table->string('endpoint', 120);
                $table->string('request_hash', 64);
                $table->string('status', 20)->default('processing'); // processing, completed, failed
                $table->unsignedSmallInteger('status_code')->nullable();
                $table->json('response_json')->nullable();
                $table->timestamp('expires_at');
                $table->timestamps();

                $table->unique(['user_id', 'idempotency_key', 'endpoint'], 'uniq_idemp_user_key_ep');
                $table->index('expires_at', 'idx_idemp_expires_at');
            });
        }

        if (Schema::hasTable('work_order_logs')) {
            Schema::table('work_order_logs', function (Blueprint $table) {
                if (!Schema::hasColumn('work_order_logs', 'society_id')) {
                    $table->foreignId('society_id')->nullable()->after('work_order_id')->constrained('societies')->nullOnDelete();
                }
                if (!Schema::hasColumn('work_order_logs', 'actor_role')) {
                    $table->string('actor_role', 40)->nullable()->after('user_id');
                }
                if (!Schema::hasColumn('work_order_logs', 'source')) {
                    $table->string('source', 30)->nullable()->after('notes');
                }
                if (!Schema::hasColumn('work_order_logs', 'metadata')) {
                    $table->json('metadata')->nullable()->after('source');
                }
            });

            if (!Schema::hasIndex('work_order_logs', 'idx_wo_logs_soc_date')) {
                Schema::table('work_order_logs', function (Blueprint $table) {
                    $table->index(['society_id', 'created_at'], 'idx_wo_logs_soc_date');
                });
            }
        }

        if (Schema::hasTable('asset_checklist_logs')) {
            Schema::table('asset_checklist_logs', function (Blueprint $table) {
                if (!Schema::hasColumn('asset_checklist_logs', 'actor_role')) {
                    $table->string('actor_role', 40)->nullable()->after('user_id');
                }
                if (!Schema::hasColumn('asset_checklist_logs', 'source')) {
                    $table->string('source', 30)->nullable()->after('notes');
                }
                if (!Schema::hasColumn('asset_checklist_logs', 'metadata')) {
                    $table->json('metadata')->nullable()->after('source');
                }
            });
        }

        if (Schema::hasTable('work_orders')) {
            if (!Schema::hasIndex('work_orders', 'idx_wo_soc_created')) {
                Schema::table('work_orders', function (Blueprint $table) {
                    $table->index(['society_id', 'created_at'], 'idx_wo_soc_created');
                });
            }
            if (!Schema::hasIndex('work_orders', 'idx_wo_soc_number')) {
                Schema::table('work_orders', function (Blueprint $table) {
                    $table->index(['society_id', 'wo_number'], 'idx_wo_soc_number');
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('work_orders')) {
            if (Schema::hasIndex('work_orders', 'idx_wo_soc_number')) {
                Schema::table('work_orders', fn (Blueprint $table) => $table->dropIndex('idx_wo_soc_number'));
            }
            if (Schema::hasIndex('work_orders', 'idx_wo_soc_created')) {
                Schema::table('work_orders', fn (Blueprint $table) => $table->dropIndex('idx_wo_soc_created'));
            }
        }

        if (Schema::hasTable('asset_checklist_logs')) {
            Schema::table('asset_checklist_logs', function (Blueprint $table) {
                foreach (['metadata', 'source', 'actor_role'] as $col) {
                    if (Schema::hasColumn('asset_checklist_logs', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('work_order_logs')) {
            if (Schema::hasIndex('work_order_logs', 'idx_wo_logs_soc_date')) {
                Schema::table('work_order_logs', fn (Blueprint $table) => $table->dropIndex('idx_wo_logs_soc_date'));
            }
            Schema::table('work_order_logs', function (Blueprint $table) {
                foreach (['metadata', 'source', 'actor_role'] as $col) {
                    if (Schema::hasColumn('work_order_logs', $col)) {
                        $table->dropColumn($col);
                    }
                }
                if (Schema::hasColumn('work_order_logs', 'society_id')) {
                    $table->dropConstrainedForeignId('society_id');
                }
            });
        }

        Schema::dropIfExists('api_idempotency_keys');
    }
};
