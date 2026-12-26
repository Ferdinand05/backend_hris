<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
                $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
                $table->string('employee_number', 30)->unique();
                $table->string('full_name');
                $table->string('nickname')->nullable();
                $table->string('nik', 20)->nullable()->unique();
                $table->string('npwp', 30)->nullable();
                $table->string('bpjs_kesehatan_number', 30)->nullable();
                $table->string('bpjs_ketenagakerjaan_number', 30)->nullable();
                $table->string('gender', 15)->nullable(); // male, female
                $table->string('birth_place')->nullable();
                $table->date('birth_date')->nullable();
                $table->string('marital_status', 20)->nullable(); // single, married, divorced, widowed
                $table->string('ptkp_status', 10)->default('TK/0');
                $table->string('phone', 25)->nullable();
                $table->string('personal_email')->nullable();
                $table->text('address')->nullable();
                $table->string('emergency_contact_name')->nullable();
                $table->string('emergency_contact_phone', 25)->nullable();
                $table->string('bank_name')->nullable();
                $table->string('bank_account_number', 50)->nullable();
                $table->string('bank_account_holder')->nullable();

                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
                $table->foreignId('position_id')->nullable()->constrained('positions')->nullOnDelete();
                $table->foreignId('manager_id')->nullable()->constrained('employees')->nullOnDelete();

                $table->string('employment_status', 30)->default('permanent')->index(); // permanent, contract, probation, internship, resigned
                $table->date('join_date');
                $table->date('resign_date')->nullable();
                $table->string('photo_path')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['department_id', 'position_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
