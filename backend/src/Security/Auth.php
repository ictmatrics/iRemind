<?php

declare(strict_types=1);

namespace IRemind\Security;

use IRemind\Models\UserModel;

final class Auth
{
    public function __construct(private readonly UserModel $users)
    {
    }

    /**
     * Authenticates requests from the Google Calendar Add-on via API key.
     *
     * @return array<string, mixed>|null
     */
    public function authenticateApiKey(): ?array
    {
        $token = get_bearer_token();
        if ($token === null || $token === '') {
            return null;
        }
        return $this->users->findByApiKey($token);
    }

    /**
     * Authenticates requests from the Android Companion App via device token.
     *
     * @return array<string, mixed>|null
     */
    public function authenticateDevice(): ?array
    {
        $token = get_bearer_token();
        if ($token === null || $token === '') {
            return null;
        }
        return $this->users->findByDeviceToken($token);
    }
}
