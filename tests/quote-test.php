<?php
declare(strict_types=1);

// Test escapování pro RouterOS bez závislostí: php tests/quote-test.php

require __DIR__ . '/../src/Sms/MikrotikSmsSender.php';

use Tomfz6\MikrotikSmsSender\Sms\MikrotikSmsSender;

$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
    echo ($ok ? 'OK   ' : 'FAIL ') . $label . "\n";
    $failures += $ok ? 0 : 1;
};

// Konkrétní případy včetně útočných vstupů
$cases = [
    ['Kod 1234', '"Kod 1234"'],
    ['$[/system reboot]', '"\$[/system reboot]"'],
    ['$(/system reboot)', '"\$(/system reboot)"'],
    ['cena $var', '"cena \$var"'],
    ['";/system reboot;"', '"\";/system reboot;\""'],
    ['a\b', '"a\\\\b"'],
    ['a\$[x]', '"a\\\\\$[x]"'],
    ['Opravdu?', '"Opravdu\?"'],
    ["radek1\nradek2\r\tx", '"radek1\nradek2\r\tx"'],
    ["a\x00b\x1Bc\x7F", '"abc"'],
    ['Příliš žluťoučký kůň', '"Příliš žluťoučký kůň"'],
    ['+420777123456', '"+420777123456"'],
];
foreach ($cases as [$input, $expected]) {
    $check(MikrotikSmsSender::quote($input) === $expected, 'quote(' . json_encode($input) . ')');
}

// Vlastnost pro náhodné vstupy: uvnitř uvozovek není žádný neescapovaný " $ ? ani řídicí znak
// a zpětné rozbalení escape sekvencí vrátí původní text (bez odstraněných řídicích znaků).
$unescape = static function (string $quoted): ?string {
    if (strlen($quoted) < 2 || $quoted[0] !== '"' || $quoted[-1] !== '"') {
        return null;
    }
    $inner = substr($quoted, 1, -1);
    $out = '';
    for ($i = 0, $n = strlen($inner); $i < $n; $i++) {
        $c = $inner[$i];
        if ($c === '\\') {
            $next = $inner[++$i] ?? null;
            if ($next === null) {
                return null; // osamocené \ na konci by escapovalo uzavírací uvozovku
            }
            $out .= ['n' => "\n", 'r' => "\r", 't' => "\t"][$next] ?? $next;
        } elseif ($c === '"' || $c === '$' || $c === '?' || ord($c) < 0x20 || ord($c) === 0x7F) {
            return null; // neescapovaný nebezpečný znak
        } else {
            $out .= $c;
        }
    }
    return $out;
};

mt_srand(42);
$alphabet = "ab \\\"\$?[]()/;\n\r\t\x00\x1B\x7F" . 'čř';
$propertyOk = true;
for ($round = 0; $round < 5000; $round++) {
    $input = '';
    for ($len = mt_rand(0, 30); $len > 0; $len--) {
        $input .= $alphabet[mt_rand(0, strlen($alphabet) - 1)];
    }
    $expected = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $input);
    if ($unescape(MikrotikSmsSender::quote($input)) !== $expected) {
        $propertyOk = false;
        echo 'Selhalo pro vstup: ' . json_encode($input) . "\n";
        break;
    }
}
$check($propertyOk, 'náhodné vstupy: nic neescapovaného, beze ztráty textu (5000×)');

echo $failures === 0 ? "\nVše OK\n" : "\nChyb: $failures\n";
exit($failures === 0 ? 0 : 1);
