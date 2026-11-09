<?php

declare(strict_types=1);

namespace App\Repository;

use App\Models\User;

final class UserRepository
{
    public function find(int|string $id): ?User
    {
        $user = User::query()->find($id);

        return $user instanceof User ? $user : null;
    }

    public function findByEmail(string $email): ?User
    {
        $user = User::query()->where('email', $email)->first();

        return $user instanceof User ? $user : null;
    }

    public function create(array $attributes): User
    {
        return User::query()->create($attributes);
    }
}
