<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('attendance_corrections');
        Schema::dropIfExists('attendance_daily_summaries');
        Schema::dropIfExists('attendance_raw_logs');
    }

    public function down(): void
    {
        // Legacy attendance tables are intentionally not recreated.
    }
};
