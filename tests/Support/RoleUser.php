<?php

namespace Ashraf\SeoPanel\Tests\Support;

/** Like a user with spatie/laravel-permission. */
class RoleUser extends User
{
    public array $roles = [];

    public function hasRole(string $role): bool
    {
        return in_array($role, $this->roles, true);
    }
}
