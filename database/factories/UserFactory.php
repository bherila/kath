<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => 'Test Person',
            'email' => Str::lower(Str::random(12)).'@example.test',
            'password' => Str::random(32),
            'oauth_provider' => 'bherila',
            'oauth_subject' => Str::random(12),
        ];
    }
}
