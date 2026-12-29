<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ResetPasswordRequest;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Http\Requests\Admin\UserIndexRequest;
use App\Http\Resources\Auth\UserResource;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    /**
     * Daftar akun pengguna terpaginasi dengan pencarian nama/email dan filter role/status.
     *
     * Mengembalikan 200 dengan koleksi pengguna beserta ringkasan karyawan tertaut bila ada.
     */
    public function index(UserIndexRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $query = User::query()
            ->with('employee:id,user_id,uuid,employee_number,full_name');

        if (isset($filters['search']) && trim((string) $filters['search']) !== '') {
            $search = trim((string) $filters['search']);
            $like = '%'.$search.'%';

            $query->where(function (Builder $query) use ($like): void {
                $query->where('name', 'ilike', $like)
                    ->orWhere('email', 'ilike', $like);
            });
        }

        if (isset($filters['role']) && $filters['role'] !== null) {
            $query->where('role', $filters['role']);
        }

        if (array_key_exists('is_active', $filters)) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $users = $query
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($request->integer('per_page', 15))
            ->withQueryString();

        return UserResource::collection($users);
    }

    /**
     * Buat akun pengguna dan opsional tautkan ke karyawan dalam satu transaksi.
     *
     * Mengembalikan 201 dengan data pengguna, atau 422 bila validasi gagal.
     */
    public function store(StoreUserRequest $request): UserResource
    {
        $validated = $request->validated();
        $employeeId = $validated['employee_id'] ?? null;
        unset($validated['employee_id']);

        $user = DB::transaction(function () use ($validated, $employeeId): User {
            $user = User::query()->create($validated);

            if ($employeeId !== null) {
                Employee::query()->whereKey($employeeId)->update(['user_id' => $user->id]);
            }

            return $user;
        });

        $user->load('employee:id,user_id,uuid,employee_number,full_name');

        return new UserResource($user);
    }

    /**
     * Perbarui akun pengguna, tautan karyawan, dan cabut semua token bila dinonaktifkan.
     *
     * Mengembalikan 200 dengan data pengguna terbaru, atau 422 bila validasi gagal.
     */
    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $validated = $request->validated();
        $employeeProvided = array_key_exists('employee_id', $validated);
        $employeeId = $validated['employee_id'] ?? null;
        unset($validated['employee_id']);

        if (array_key_exists('password', $validated) && $validated['password'] === null) {
            unset($validated['password']);
        }

        DB::transaction(function () use ($user, $validated, $employeeProvided, $employeeId): void {
            $user->update($validated);

            if ($employeeProvided) {
                if ($employeeId === null) {
                    Employee::query()->where('user_id', $user->id)->update(['user_id' => null]);
                } else {
                    Employee::query()
                        ->where('user_id', $user->id)
                        ->whereKeyNot($employeeId)
                        ->update(['user_id' => null]);

                    Employee::query()->whereKey($employeeId)->update(['user_id' => $user->id]);
                }
            }

            if (array_key_exists('is_active', $validated) && ! $validated['is_active']) {
                $user->tokens()->delete();
            }
        });

        $user->load('employee:id,user_id,uuid,employee_number,full_name');

        return new UserResource($user);
    }

    /**
     * Reset password pengguna dan cabut semua token lamanya.
     *
     * Mengembalikan 204 No Content, atau 422 bila validasi gagal.
     */
    public function resetPassword(ResetPasswordRequest $request, User $user): Response
    {
        DB::transaction(function () use ($request, $user): void {
            $user->update(['password' => $request->validated('password')]);
            $user->tokens()->delete();
        });

        return response()->noContent();
    }
}
