<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->unsignedSmallInteger('break_minutes')->default(60)->after('clock_out_time');
            $table->softDeletes();
        });

        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn(['break_start_time', 'break_end_time']);
        });
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->time('break_start_time')->nullable()->after('clock_out_time');
            $table->time('break_end_time')->nullable()->after('break_start_time');
        });

        Schema::table('shifts', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn('break_minutes');
        });
    }
};
