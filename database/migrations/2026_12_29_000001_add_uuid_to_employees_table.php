<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->after('id');
        });

        DB::table('employees')
            ->whereNull('uuid')
            ->update(['uuid' => DB::raw('gen_random_uuid()')]);

        DB::statement('ALTER TABLE employees ALTER COLUMN uuid SET NOT NULL');

        Schema::table('employees', function (Blueprint $table) {
            $table->unique('uuid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropUnique(['uuid']);
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('uuid');
        });
    }
};
