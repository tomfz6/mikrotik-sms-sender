<?php
declare(strict_types=1);

namespace Tomfz6\MikrotikSmsSender\Sms;

use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use Tomfz6\MikrotikSmsSender\Exception\CommandException;
use Tomfz6\MikrotikSmsSender\Exception\ConnectionException;
use Tomfz6\MikrotikSmsSender\Exception\DeliveryUnknownException;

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

    /**
     * Odeslání přes jednu ze dvou výchozích bran (porty 35822/35823). Pro libovolný port viz sendToPort().
     *
     * @throws ConnectionException       spojení nebo přihlášení selhalo, SMS určitě neodešla
     * @throws CommandException          RouterOS vrátil chybu, SMS neodešla
     * @throws DeliveryUnknownException  spojení spadlo nebo vypršel čas po spuštění příkazu, SMS mohla odejít
     */
    public function send(string $phoneE164, string $message, int $gateway = self::Gateway1, string $lteIf = 'lte'): void
    {
        $port = match ($gateway) {
            self::Gateway1 => 35822,
            self::Gateway2 => 35823,
            default => throw new \InvalidArgumentException('Unknown gateway.'),
        };

        $this->sendToPort($port, $phoneE164, $message, $lteIf);
    }

    /**
     * Odeslání přes RouterOS na libovolném SSH portu hostu (každý MikroTik za NATem má vlastní port).
     *
     * @throws ConnectionException       spojení nebo přihlášení selhalo, SMS určitě neodešla
     * @throws CommandException          RouterOS vrátil chybu, SMS neodešla
     * @throws DeliveryUnknownException  spojení spadlo nebo vypršel čas po spuštění příkazu, SMS mohla odejít
     */
    public function sendToPort(int $port, string $phoneE164, string $message, string $lteIf = 'lte'): void
    {
        if ($port < 1 || $port > 65535) {
            throw new \InvalidArgumentException("Invalid port {$port}.");
        }

        // název rozhraní jde do příkazu bez uvozovek, proto jen bezpečné znaky
        if (!\preg_match('/^[\w.-]+$/D', $lteIf)) {
            throw new \InvalidArgumentException('Invalid LTE interface name.');
        }

        $cmd = sprintf(
            '/tool sms send %s phone-number=%s message=%s',
            $lteIf,
            self::quote($phoneE164),
            self::quote($message),
        );

        $ssh = $this->connect($port);

        try {
            $ssh->setTimeout($this->timeout);
            $ssh->exec($cmd);
        } catch (\Throwable $e) {
            throw new DeliveryUnknownException("Connection failed after the command was sent, SMS may have been sent: {$e->getMessage()}", previous: $e);
        }

        if ($ssh->isTimeout()) {
            throw new DeliveryUnknownException("RouterOS did not finish within {$this->timeout} s, SMS may have been sent.");
        }

        $error = $ssh->getStdError();
        if ($error !== '') {
            throw new CommandException("RouterOS error: {$error}");
        }
    }

    /**
     * Přečte inbox SMS routeru na daném SSH portu. Nic nemaže, viz removeFromInbox().
     *
     * Uživatel na routeru potřebuje policy read (čtení) a write (mazání). Příjem se na routeru zapíná
     * příkazem /tool sms set receive-enabled=yes port=lte.
     *
     * @throws ConnectionException  spojení nebo přihlášení selhalo
     * @throws CommandException     RouterOS nevrátil kompletní výpis (chyba, oprávnění, vypršení času)
     */
    public function readInbox(int $port): Inbox
    {
        $nonce = InboxOutput::nonce();
        $output = $this->execute($port, InboxOutput::readScript($nonce));

        try {
            return InboxOutput::parse($output, $nonce);
        } catch (\RuntimeException $e) {
            throw new CommandException($e->getMessage(), previous: $e);
        }
    }

    /**
     * Smaže SMS z inboxu routeru. Mažte jen to, co aplikace už bezpečně uložila.
     *
     * @param list<string> $ids  interní id RouterOS z readInbox() (InboxMessage::$id)
     * @throws \InvalidArgumentException  prázdný seznam nebo id, které není interní id RouterOS
     * @throws ConnectionException        spojení nebo přihlášení selhalo, nic se nesmazalo
     * @throws CommandException           RouterOS vrátil chybu nebo nedoběhl včas
     */
    public function removeFromInbox(int $port, array $ids): void
    {
        $output = \trim($this->execute($port, InboxOutput::removeScript($ids)));
        if ($output !== '') {
            throw new CommandException('RouterOS error: ' . \mb_substr($output, 0, 200));
        }
    }

    /**
     * Spustí příkaz, který nic neodesílá, a vrátí jeho výstup. Každé selhání je CommandException.
     */
    private function execute(int $port, string $command): string
    {
        $ssh = $this->connect($port);

        try {
            $ssh->setTimeout($this->timeout);
            $output = $ssh->exec($command);
        } catch (\Throwable $e) {
            throw new CommandException("Connection failed while running the command: {$e->getMessage()}", previous: $e);
        }

        if ($ssh->isTimeout()) {
            throw new CommandException("RouterOS did not finish within {$this->timeout} s.");
        }

        $error = $ssh->getStdError();
        if ($error !== '') {
            throw new CommandException("RouterOS error: {$error}");
        }

        return \is_string($output) ? $output : '';
    }

    /**
     * @throws ConnectionException
     */
    private function connect(int $port): SSH2
    {
        if ($port < 1 || $port > 65535) {
            throw new \InvalidArgumentException("Invalid port {$port}.");
        }

        try {
            $ssh = new SSH2($this->host, $port, $this->timeout);
            $loggedIn = $this->password !== null
                ? $ssh->login($this->username, $this->password)
                : $ssh->login($this->username, PublicKeyLoader::loadPrivateKey((string) \file_get_contents((string) $this->privateKeyPath)));
        } catch (\Throwable $e) {
            throw new ConnectionException("Cannot connect to {$this->host}:{$port}: {$e->getMessage()}", previous: $e);
        }

        if (!$loggedIn) {
            throw new ConnectionException('SSH login failed.');
        }

        return $ssh;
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
