<?php

namespace App\Security;

/**
 * The signed-in operator, as the legacy app knows them.
 *
 * Mirrors the CI3 session contract exactly (AGENTS.md §5):
 * `user_id`, `user_email`, `user_role`, `user_outlet` — plus the display name
 * and the active language, because the shell needs both.
 *
 * role semantics are the legacy ones and must not be reinterpreted:
 *   1   super admin (full access, including settings)
 *   <2  admin level
 *   <3  manager level
 *   <6  regular staff
 */
final class SessionUser
{
    public function __construct(
        public readonly int $id,
        public readonly string $email,
        public readonly int $role,
        public readonly int $outlet,
        public readonly string $name,
        public readonly string $locale,
        public readonly string $sessionId,
    ) {
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 1;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'role' => $this->role,
            'outlet' => $this->outlet,
            'name' => $this->name,
            'locale' => $this->locale,
        ];
    }
}
