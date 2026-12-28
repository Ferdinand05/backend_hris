<?php

namespace Tests\Concerns;

use App\Models\User;

trait InteractsWithAdminApi
{
    /**
     * Create a user with the given role and return bearer authorization headers.
     *
     * @return array<string, string>
     */
    protected function adminHeaders(string $role = 'super_admin'): array
    {
        $user = User::factory()->create([
            'role' => $role,
            'is_active' => true,
        ]);

        return $this->bearerHeaders($user);
    }

    /**
     * Return bearer authorization headers for a user.
     *
     * @return array<string, string>
     */
    protected function bearerHeaders(User $user): array
    {
        return ['Authorization' => 'Bearer '.$user->createToken('api-token')->plainTextToken];
    }
}
