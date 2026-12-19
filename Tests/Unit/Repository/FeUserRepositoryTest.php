<?php

declare(strict_types=1);

namespace SASolutions\SaMfaFrontend\Tests\Unit\Repository;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SASolutions\SaMfaFrontend\Repository\FeUserRepository;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class FeUserRepositoryTest extends UnitTestCase
{
    public static function users(): array
    {
        return [
            'active' => [['tx_samfafrontend_config' => '{"email":{"active":true}}'], true],
            'inactive' => [['tx_samfafrontend_config' => '{"email":{"active":false}}'], false],
            'active as text is not active' => [['tx_samfafrontend_config' => '{"email":{"active":"1"}}'], false],
            'empty' => [['tx_samfafrontend_config' => ''], false],
            'null' => [['tx_samfafrontend_config' => null], false],
            'no column' => [[], false],
            'broken JSON' => [['tx_samfafrontend_config' => '{"email":'], false],
        ];
    }

    #[Test]
    #[DataProvider('users')]
    public function mfaIsActiveOnlyWithAnExplicitTrue(array $user, bool $expected): void
    {
        self::assertSame($expected, FeUserRepository::isMfaActive($user));
    }
}
