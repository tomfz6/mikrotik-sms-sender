<?php
declare(strict_types=1);

// Test odesílače bez reálného routeru: php tests/sender-test.php

require __DIR__ . '/../vendor/autoload.php';

use Tomfz6\MikrotikSmsSender\Exception\ConnectionException;
use Tomfz6\MikrotikSmsSender\Exception\SmsSenderException;
use Tomfz6\MikrotikSmsSender\Sms\MikrotikSmsSender;

$failures = 0;
$expectException = static function (callable $fn, string $class, string $label) use (&$failures): void {
    try {
        $fn();
        $ok = false;
    } catch (\Throwable $e) {
        $ok = $e instanceof $class;
    }
    echo ($ok ? 'OK   ' : 'FAIL ') . $label . "\n";
    $failures += $ok ? 0 : 1;
};

$sender = new MikrotikSmsSender('127.0.0.1', 'user', 'pass', null, 2);

$expectException(fn() => $sender->send('+420777123456', 'x', 99), \InvalidArgumentException::class, 'neznámá brána');
$expectException(fn() => $sender->sendToPort(0, '+420777123456', 'x'), \InvalidArgumentException::class, 'neplatný port');
$expectException(fn() => $sender->sendToPort(22, '+420777123456', 'x', 'lte; /system reboot'), \InvalidArgumentException::class, 'nebezpečný název rozhraní');

// port 1 na localhostu je zavřený → spojení selže dřív, než se cokoli pošle
$expectException(fn() => $sender->sendToPort(1, '+420777123456', 'x'), ConnectionException::class, 'nedostupný router → ConnectionException');
$expectException(fn() => $sender->sendToPort(1, '+420777123456', 'x'), \RuntimeException::class, 'zpětná kompatibilita: stále RuntimeException');
$expectException(fn() => $sender->send('+420777123456', 'x'), SmsSenderException::class, 'send() používá stejné výjimky');

echo $failures === 0 ? "\nVše OK\n" : "\nChyb: $failures\n";
exit($failures === 0 ? 0 : 1);
