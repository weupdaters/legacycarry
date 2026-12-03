<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('asset_checklists')) {
            Schema::create('asset_checklists', function (Blueprint $table) {
                $table->id();
                $table->foreignId('society_id')->constrained('societies')->onDelete('cascade');
                $table->foreignId('asset_id')->nullable()->constrained('facility_assets')->cascadeOnDelete();
                $table->string('category', 60)->nullable(); // Applies to all assets of category when asset_id is null
                $table->string('title', 200);
                $table->text('description')->nullable();
                $table->enum('frequency', ['daily', 'weekly', 'monthly'])->default('daily');
                $table->json('items'); // Array of {key, label, type(boolean|number|text|select), unit, min, max, required, options}
                $table->boolean('requires_photo')->default(true);
                $table->boolean('requires_qr_scan')->default(true);
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['society_id', 'is_active'], 'idx_checklists_soc_active');
                $table->index(['asset_id', 'frequency'], 'idx_checklists_asset_freq');
            });
        }

        if (!Schema::hasTable('asset_checklist_logs')) {
            Schema::create('asset_checklist_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('checklist_id')->constrained('asset_checklists')->onDelete('cascade');
                $table->foreignId('asset_id')->constrained('facility_assets')->onDelete('cascade');
                $table->foreignId('society_id')->constrained('societies')->onDelete('cascade');
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->json('responses'); // Key-value map of submitted answers
                $table->string('photo_path')->nullable();
                $table->boolean('qr_scanned')->default(false);
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->enum('overall_status', ['ok', 'attention_needed', 'critical'])->default('ok');
                $table->text('notes')->nullable();
                $table->timestamp('inspected_at')->useCurrent();
                $table->timestamps();

                $table->index(['society_id', 'inspected_at'], 'idx_chk_logs_soc_date');
                $table->index(['asset_id', 'inspected_at'], 'idx_chk_logs_asset_date');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_checklist_logs');
        Schema::dropIfExists('asset_checklists');
    }
};
