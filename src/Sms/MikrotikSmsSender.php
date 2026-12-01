<?php
declare(strict_types=1);

namespace Tomfz6\MikrotikSmsSender\Sms;

use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;

final class MikrotikSmsSender
{
    public const Gateway1 = 1; // port 35822
    public const Gateway2 = 2; // port 35823

    public function __construct(
        private readonly string $host,
        private readonly string $username,
        private readonly ?string $password = null,        // vyplň JEDNO: password XOR privateKeyPath
        private readonly ?string $privateKeyPath = null,  // viz DI schema
        private readonly int $timeout = 10,
    ) {
        if (($this->password === null) === ($this->privateKeyPath === null)) {
            throw new \InvalidArgumentException('Configure either password OR privateKeyPath.');
        }
    }

    public function send(string $phoneE164, string $message, int $gateway = self::Gateway1, string $lteIf = 'lte'): void
    {
        $port = match ($gateway) {
            self::Gateway1 => 35822,
            self::Gateway2 => 35823,
            default => throw new \InvalidArgumentException('Unknown gateway.'),
        };

        $ssh = new SSH2($this->host, $port, timeout: $this->timeout);

        $loggedIn = $this->password !== null
            ? $ssh->login($this->username, $this->password)
            : $ssh->login($this->username, PublicKeyLoader::loadPrivateKey(\file_get_contents($this->privateKeyPath)));

        if (!$loggedIn) {
            throw new \RuntimeException('SSH login failed.');
        }

        $cmd = sprintf(
            '/tool sms send %s phone-number=%s message=%s',
            $lteIf,
            self::quote($phoneE164),
            self::quote($message),
        );

        $output = $ssh->exec($cmd);
        $error  = method_exists($ssh, 'getStdError') ? $ssh->getStdError() : '';

        if ($error !== null && $error !== '') {
            throw new \RuntimeException("RouterOS error: {$error}");
        }
        // volitelně: log $output
    }

    /**
     * Řetězec v uvozovkách pro RouterOS CLI.
     *
     * RouterOS uvnitř "…" vyhodnocuje $proměnné a $[příkazy], proto se escapuje i $ (jinak by text SMS
     * mohl spustit příkaz na routeru), dále \ " ? a konce řádků/tabulátory. Ostatní řídicí znaky se odstraní.
     */
    public static function quote(string $value): string
    {
        $value = \preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value) ?? '';

        return '"' . \strtr($value, [
            '\\' => '\\\\',
            '"' => '\\"',
            '$' => '\\$',
            '?' => '\\?',
            "\n" => '\\n',
            "\r" => '\\r',
            "\t" => '\\t',
        ]) . '"';
    }
}
