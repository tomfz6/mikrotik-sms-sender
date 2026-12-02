<?php
declare(strict_types=1);

namespace Tomfz6\MikrotikSmsSender\Tests\Sms;

use PHPUnit\Framework\TestCase;
use Tomfz6\MikrotikSmsSender\Sms\MikrotikSmsSender;

final class MikrotikSmsSenderTest extends TestCase
{
    public function testConstructorWithPassword(): void
    {
        $sender = new MikrotikSmsSender(
            host: '192.168.1.1',
            username: 'admin',
            password: 'secret'
        );

        $this->assertInstanceOf(MikrotikSmsSender::class, $sender);
    }

    public function testConstructorWithPrivateKey(): void
    {
        // Create a temporary key file for testing
        $keyPath = sys_get_temp_dir() . '/test_key_' . uniqid();
        file_put_contents($keyPath, 'test-key-content');

        try {
            $sender = new MikrotikSmsSender(
                host: '192.168.1.1',
                username: 'admin',
                privateKeyPath: $keyPath
            );

            $this->assertInstanceOf(MikrotikSmsSender::class, $sender);
        } finally {
            if (file_exists($keyPath)) {
                unlink($keyPath);
            }
        }
    }

    public function testConstructorThrowsExceptionWhenBothPasswordAndPrivateKeyProvided(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Configure either password OR privateKeyPath.');

        new MikrotikSmsSender(
            host: '192.168.1.1',
            username: 'admin',
            password: 'secret',
            privateKeyPath: '/path/to/key'
        );
    }

    public function testConstructorThrowsExceptionWhenNeitherPasswordNorPrivateKeyProvided(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Configure either password OR privateKeyPath.');

        new MikrotikSmsSender(
            host: '192.168.1.1',
            username: 'admin'
        );
    }

    public function testGatewayConstants(): void
    {
        $this->assertSame(1, MikrotikSmsSender::Gateway1);
        $this->assertSame(2, MikrotikSmsSender::Gateway2);
    }

    public function testTimeoutDefaultValue(): void
    {
        $sender = new MikrotikSmsSender(
            host: '192.168.1.1',
            username: 'admin',
            password: 'secret'
        );

        // Test that instance is created successfully with default timeout
        $this->assertInstanceOf(MikrotikSmsSender::class, $sender);
    }

    public function testCustomTimeout(): void
    {
        $sender = new MikrotikSmsSender(
            host: '192.168.1.1',
            username: 'admin',
            password: 'secret',
            timeout: 30
        );

        $this->assertInstanceOf(MikrotikSmsSender::class, $sender);
    }
}
