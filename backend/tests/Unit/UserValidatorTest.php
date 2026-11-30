<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\HttpException;
use App\Validation\UserValidator;
use PHPUnit\Framework\TestCase;

final class UserValidatorTest extends TestCase
{
    public function testValidRegistrationNormalisesEmail(): void
    {
        $clean = UserValidator::registration(['name' => ' Sam ', 'email' => ' Sam@Example.COM ', 'password' => 'secret123']);

        $this->assertSame('Sam', $clean['name']);
        $this->assertSame('sam@example.com', $clean['email']);
    }

    public function testWeakPasswordIsRejected(): void
    {
        try {
            UserValidator::registration(['name' => 'Sam', 'email' => 'sam@example.com', 'password' => 'password']);
            $this->fail('Expected error');
        } catch (HttpException $e) {
            $this->assertArrayHasKey('password', $e->fields);
        }
    }

    public function testInvalidEmailIsRejected(): void
    {
        $this->expectException(HttpException::class);
        UserValidator::login(['email' => 'not-an-email', 'password' => 'x']);
    }
}
