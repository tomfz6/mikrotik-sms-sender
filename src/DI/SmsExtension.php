<?php
declare(strict_types=1);

namespace Tomfz6\MikrotikSmsSender\DI;

use Nette\DI\CompilerExtension;
use Nette\Schema\Expect;
use Nette\Schema\Schema;
use Tomfz6\MikrotikSmsSender\Sms\MikrotikSmsSender;

final class SmsExtension extends CompilerExtension
{
    public function getConfigSchema(): Schema
    {
        return Expect::structure([
            'host' => Expect::string()->required(),
            'username' => Expect::string()->required(),
            'password' => Expect::string()->nullable(),
            'privateKeyPath' => Expect::string()->nullable(),
            'timeout' => Expect::int()->min(1)->default(10),
        ])->assert(
            fn($v) => ($v->password !== null) xor ($v->privateKeyPath !== null),
            'Configure either "password" or "privateKeyPath", not both.'
        );
    }

    public function loadConfiguration(): void
    {
        $b = $this->getContainerBuilder();
        $c = $this->config;

        $b->addDefinition($this->prefix('mikrotik'))
            ->setFactory(MikrotikSmsSender::class, [
                'host' => $c->host,
                'username' => $c->username,
                'password' => $c->password,
                'privateKeyPath' => $c->privateKeyPath,
                'timeout' => $c->timeout,
            ])
            ->setAutowired(true);
    }
}
