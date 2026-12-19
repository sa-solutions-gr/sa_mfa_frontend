<?php

declare(strict_types=1);

namespace SASolutions\SaMfaFrontend\Tests\Unit;

use SASolutions\SaMfaFrontend\Repository\FeUserRepository;

/** fe_users.tx_samfafrontend_config without a database. */
final class InMemoryFeUserRepository extends FeUserRepository
{
    /** @var array<int, array> */
    public array $configs = [];

    public function getUserConfig(int $userId): array
    {
        return $this->configs[$userId] ?? [];
    }

    public function saveUserConfig(int $userId, array $config): void
    {
        $this->configs[$userId] = json_decode((string)json_encode($config), true);
    }
}
