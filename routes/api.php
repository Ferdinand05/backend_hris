<?php

use App\Http\Controllers\Api\Admin\AttendanceController;
use App\Http\Controllers\Api\Admin\BranchController;
use App\Http\Controllers\Api\Admin\CompanySettingController;
use App\Http\Controllers\Api\Admin\DepartmentController;
use App\Http\Controllers\Api\Admin\EmployeeContractController;
use App\Http\Controllers\Api\Admin\EmployeeController;
use App\Http\Controllers\Api\Admin\EmployeeDocumentController;
use App\Http\Controllers\Api\Admin\EmployeeJobHistoryController;
use App\Http\Controllers\Api\Admin\EmployeeScheduleController;
use App\Http\Controllers\Api\Admin\PositionController;
use App\Http\Controllers\Api\Admin\ShiftController;
use App\Http\Controllers\Api\Admin\UserController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\Ess\AttendanceController as EssAttendanceController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    // Public
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

    // Authenticated
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

Route::prefix('admin')
    ->middleware(['auth:sanctum', 'role:super_admin,hr_admin'])
    ->group(function () {
        Route::get('/company-settings', [CompanySettingController::class, 'show']);
        Route::put('/company-settings', [CompanySettingController::class, 'update']);

        Route::apiResource('branches', BranchController::class);
        Route::apiResource('departments', DepartmentController::class);
        Route::apiResource('positions', PositionController::class);
        Route::apiResource('employees', EmployeeController::class)->whereUuid('employee');

        Route::prefix('employees/{employee}')
            ->whereUuid('employee')
            ->scopeBindings()
            ->group(function () {
                Route::get('/contracts', [EmployeeContractController::class, 'index']);
                Route::post('/contracts', [EmployeeContractController::class, 'store']);
                Route::put('/contracts/{contract}', [EmployeeContractController::class, 'update']);
                Route::delete('/contracts/{contract}', [EmployeeContractController::class, 'destroy']);

                Route::get('/documents', [EmployeeDocumentController::class, 'index']);
                Route::post('/documents', [EmployeeDocumentController::class, 'store']);
                Route::delete('/documents/{document}', [EmployeeDocumentController::class, 'destroy']);

                Route::get('/job-histories', [EmployeeJobHistoryController::class, 'index']);
                Route::post('/job-histories', [EmployeeJobHistoryController::class, 'store']);
                Route::put('/job-histories/{jobHistory}', [EmployeeJobHistoryController::class, 'update']);
            });

        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::put('/users/{user}', [UserController::class, 'update']);
        Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword']);
    });

Route::middleware(['auth:sanctum', 'role:super_admin,hr_admin'])->group(function () {
    Route::get('/shifts', [ShiftController::class, 'index']);
    Route::post('/shifts', [ShiftController::class, 'store']);
    Route::put('/shifts/{shift}', [ShiftController::class, 'update']);
    Route::delete('/shifts/{shift}', [ShiftController::class, 'destroy']);

    Route::get('/employee-schedules', [EmployeeScheduleController::class, 'index']);
    Route::post('/employee-schedules', [EmployeeScheduleController::class, 'store']);
    Route::post('/employee-schedules/batch', [EmployeeScheduleController::class, 'batch']);
    Route::put('/employee-schedules/{employeeSchedule}', [EmployeeScheduleController::class, 'update']);
    Route::delete('/employee-schedules/{employeeSchedule}', [EmployeeScheduleController::class, 'destroy']);

    Route::get('/attendances', [AttendanceController::class, 'index']);
    Route::post('/attendances/manual', [AttendanceController::class, 'manual']);
    Route::patch('/attendances/{attendance}', [AttendanceController::class, 'update']);
});

Route::prefix('attendances')
    ->middleware('auth:sanctum')
    ->group(function () {
        Route::get('/today', [EssAttendanceController::class, 'today']);
        Route::post('/clock-in', [EssAttendanceController::class, 'clockIn']);
        Route::post('/clock-out', [EssAttendanceController::class, 'clockOut']);
    });
