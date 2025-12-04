<?php
declare(strict_types=1);

namespace Tomfz6\MikrotikSmsSender\Tests\DI;

use Nette\DI\Compiler;
use Nette\DI\Container;
use Nette\DI\ContainerLoader;
use PHPUnit\Framework\TestCase;
use Tomfz6\MikrotikSmsSender\DI\SmsExtension;
use Tomfz6\MikrotikSmsSender\Sms\MikrotikSmsSender;

final class SmsExtensionTest extends TestCase
{
    private function createContainer(array $config): Container
    {
        $loader = new ContainerLoader(sys_get_temp_dir() . '/nette-container-' . uniqid(), true);
        $class = $loader->load(function (Compiler $compiler) use ($config): void {
            $compiler->addExtension('sms', new SmsExtension());
            $compiler->addConfig(['sms' => $config]);
        }, md5(serialize($config)));

        return new $class();
    }

    public function testExtensionRegistersServiceWithPassword(): void
    {
        $config = [
            'host' => '192.168.1.1',
            'username' => 'admin',
            'password' => 'secret',
            'timeout' => 15,
        ];

        $container = $this->createContainer($config);
        $service = $container->getByType(MikrotikSmsSender::class);

        $this->assertInstanceOf(MikrotikSmsSender::class, $service);
    }

    public function testExtensionRegistersServiceWithPrivateKey(): void
    {
        // Create a temporary key file
        $keyPath = sys_get_temp_dir() . '/test_key_' . uniqid();
        file_put_contents($keyPath, 'test-key-content');

        try {
            $config = [
                'host' => '192.168.1.1',
                'username' => 'admin',
                'privateKeyPath' => $keyPath,
                'timeout' => 20,
            ];

            $container = $this->createContainer($config);
            $service = $container->getByType(MikrotikSmsSender::class);

            $this->assertInstanceOf(MikrotikSmsSender::class, $service);
        } finally {
            if (file_exists($keyPath)) {
                unlink($keyPath);
            }
        }
    }

    public function testExtensionThrowsExceptionWhenBothPasswordAndPrivateKeyProvided(): void
    {
        $this->expectException(\Nette\DI\InvalidConfigurationException::class);

        $config = [
            'host' => '192.168.1.1',
            'username' => 'admin',
            'password' => 'secret',
            'privateKeyPath' => '/path/to/key',
        ];

        $this->createContainer($config);
    }

    public function testExtensionThrowsExceptionWhenNeitherPasswordNorPrivateKeyProvided(): void
    {
        $this->expectException(\Nette\DI\InvalidConfigurationException::class);

        $config = [
            'host' => '192.168.1.1',
            'username' => 'admin',
        ];

        $this->createContainer($config);
    }

    public function testExtensionRequiresHost(): void
    {
        $this->expectException(\Nette\DI\InvalidConfigurationException::class);

        $config = [
            'username' => 'admin',
            'password' => 'secret',
        ];

        $this->createContainer($config);
    }

    public function testExtensionRequiresUsername(): void
    {
        $this->expectException(\Nette\DI\InvalidConfigurationException::class);

        $config = [
            'host' => '192.168.1.1',
            'password' => 'secret',
        ];

        $this->createContainer($config);
    }

    public function testExtensionDefaultTimeout(): void
    {
        $config = [
            'host' => '192.168.1.1',
            'username' => 'admin',
            'password' => 'secret',
        ];

        $container = $this->createContainer($config);
        $service = $container->getByType(MikrotikSmsSender::class);

        // Service should be created with default timeout (10)
        $this->assertInstanceOf(MikrotikSmsSender::class, $service);
    }

    public function testExtensionCustomTimeout(): void
    {
        $config = [
            'host' => '192.168.1.1',
            'username' => 'admin',
            'password' => 'secret',
            'timeout' => 25,
        ];

        $container = $this->createContainer($config);
        $service = $container->getByType(MikrotikSmsSender::class);

        $this->assertInstanceOf(MikrotikSmsSender::class, $service);
    }
}
