<?php
declare(strict_types=1);

// Test čtení inboxu bez reálného routeru: php tests/inbox-test.php

require __DIR__ . '/../vendor/autoload.php';

use Tomfz6\MikrotikSmsSender\Exception\ConnectionException;
use Tomfz6\MikrotikSmsSender\Sms\InboxOutput;
use Tomfz6\MikrotikSmsSender\Sms\MikrotikSmsSender;

$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
    echo ($ok ? 'OK   ' : 'FAIL ') . $label . "\n";
    $failures += $ok ? 0 : 1;
};
$expectException = static function (callable $fn, string $class, string $label, string $messagePrefix = '') use (&$failures): void {
    try {
        $fn();
        $ok = false;
    } catch (\Throwable $e) {
        $ok = $e instanceof $class && \str_starts_with($e->getMessage(), $messagePrefix);
    }
    echo ($ok ? 'OK   ' : 'FAIL ') . $label . "\n";
    $failures += $ok ? 0 : 1;
};

$n = InboxOutput::nonce();
$begin = "#SMS-BEGIN-{$n}#";
$end = "#SMS-END-{$n}#";
$eom = "#EOM-{$n}#";

// nonce
$check(\preg_match('/^[0-9a-f]{24}$/D', $n) === 1, 'nonce je 24 hex znaků');
$check(InboxOutput::nonce() !== $n, 'nonce je pokaždé jiný');
$expectException(fn() => InboxOutput::readScript('abc"; /system reboot; "'), \InvalidArgumentException::class, 'readScript odmítne neplatný nonce');
$expectException(fn() => InboxOutput::parse('', 'short'), \InvalidArgumentException::class, 'parse odmítne neplatný nonce');


// výstup tak, jak ho RouterOS vrací přes SSH (CRLF), dvě SMS, druhá na dva řádky
$output = "{$begin}\r\n"
    . "#RX#true\r\n"
    . "#ID#*1\r\n#PHONE#+420777123456\r\n#TS#nov/23/2026 10:15:02\r\n#MSG#Diky, kod sedi\r\n{$eom}\r\n"
    . "#ID#*1A\r\n#PHONE#+420602000111\r\n#TS#2026-11-23 11:00:00 GMT +1\r\n#MSG#Prvni radek\r\ndruhy #ID# radek\r\n{$eom}\r\n"
    . "{$end}\r\n";

$inbox = InboxOutput::parse($output, $n);
$check($inbox->receiveEnabled === true, 'příjem zapnutý');
$check(\count($inbox->messages) === 2, 'dvě SMS');

[$first, $second] = $inbox->messages;
$check($first->id === '*1', 'id první SMS');
$check($first->phone === '+420777123456', 'číslo první SMS');
$check($first->timestamp === 'nov/23/2026 10:15:02', 'čas první SMS tak, jak ho vypsal RouterOS');
$check($first->message === 'Diky, kod sedi', 'text první SMS');
$check($first->receivedAt()?->format('Y-m-d H:i:s') === '2026-11-23 10:15:02', 'receivedAt()');
$check($second->id === '*1A', 'id druhé SMS');
$check($second->message === "Prvni radek\ndruhy #ID# radek", 'text na dva řádky');

// výpis s jiným nonce (starý nebo cizí) se nepřijme
$expectException(fn() => InboxOutput::parse($output, InboxOutput::nonce()), \RuntimeException::class, 'výpis s jiným nonce se odmítne', 'RouterOS did not return the inbox listing');

// otisk závisí na bráně, stejná SMS na dvou branách jsou dva záznamy
$check($first->hash('G1') !== $first->hash('G2'), 'otisk závisí na bráně');
$check($first->hash('G1') === InboxOutput::parse($output, $n)->messages[0]->hash('G1'), 'otisk je stabilní');


// text SMS se značkami (bez nonce) nerozbije výpis a nepodvrhne záznam
$evil = "{$begin}\n#RX#yes\n"
    . "#ID#*2\n#PHONE#+420777000111\n#TS#2026-11-23 12:00:00\n"
    . "#MSG#a\n#EOM#\n#ID#*3\n#PHONE#+420602999999\n#TS#x\n#MSG#podvrh\n#EOM#\n#SMS-END#\nkonec\n{$eom}\n"
    . "#ID#*4\n#PHONE#+420777000222\n#TS#2026-11-23 12:01:00\n#MSG#dalsi\n{$eom}\n"
    . "{$end}\n";
$evilInbox = InboxOutput::parse($evil, $n);
$check(\count($evilInbox->messages) === 2, 'útočný text: jen dvě skutečné SMS');
$check($evilInbox->messages[0]->id === '*2' && \str_contains($evilInbox->messages[0]->message, '#ID#*3'), 'útočný text zůstane textem první SMS');
$check($evilInbox->messages[1]->id === '*4' && $evilInbox->messages[1]->message === 'dalsi', 'další SMS se přečte správně');
$check($evilInbox->messages[0]->message === "a\n#EOM#\n#ID#*3\n#PHONE#+420602999999\n#TS#x\n#MSG#podvrh\n#EOM#\n#SMS-END#\nkonec", 'útočný text beze změny');


// prázdný inbox, příjem vypnutý (RouterOS v6 vypíše "false", někde "no"), neznámá hodnota
$empty = InboxOutput::parse("{$begin}\n#RX#false\n{$end}\n", $n);
$check($empty->receiveEnabled === false && $empty->messages === [], 'prázdný inbox, příjem vypnutý');
$check(InboxOutput::parse("{$begin}\n#RX#no\n{$end}\n", $n)->receiveEnabled === false, 'příjem "no"');
$check(InboxOutput::parse("{$begin}\n#RX#\n{$end}\n", $n)->receiveEnabled === null, 'neznámý stav příjmu = null');


// chyba RouterOS místo výpisu, useknutý výstup, neukončený záznam, neplatné id
$expectException(fn() => InboxOutput::parse("expected end of command (line 1 column 5)\n", $n), \RuntimeException::class, 'chyba RouterOS', 'RouterOS did not return the inbox listing: expected end of command');
$expectException(fn() => InboxOutput::parse("{$begin}\n#RX#true\n#ID#*1\n", $n), \RuntimeException::class, 'useknutý výstup', 'RouterOS did not return the inbox listing');
$expectException(fn() => InboxOutput::parse("{$begin}\n#ID#*1\n#PHONE#+420\n{$end}\n", $n), \RuntimeException::class, 'neukončený záznam', 'Unterminated SMS record *1');
$expectException(fn() => InboxOutput::parse("{$begin}\n#ID#*1\n#PHONE#+420\n#ID#*2\n{$end}\n", $n), \RuntimeException::class, 'záznam bez textu před dalším', 'Unterminated SMS record *1');
$expectException(fn() => InboxOutput::parse("{$begin}\nnecekany radek\n{$end}\n", $n), \RuntimeException::class, 'neočekávaný řádek', 'Unexpected line');
$expectException(fn() => InboxOutput::parse("{$begin}\n#ID#1; x\n#PHONE#+420\n#TS#x\n#MSG#y\n{$eom}\n{$end}\n", $n), \RuntimeException::class, 'neplatné id', 'Invalid SMS id');


// neplatné UTF-8 neshodí zápis do DB
$broken = InboxOutput::parse("{$begin}\n#ID#*2\n#PHONE#+420\n#TS#x\n#MSG#ok \xC5\n{$eom}\n{$end}\n", $n);
$check(\mb_check_encoding($broken->messages[0]->message, 'UTF-8'), 'neplatné UTF-8 se nahradí');


// do příkazu remove jdou jen interní id RouterOS, nic z obsahu SMS
$check(InboxOutput::removeScript(['*1', '*1A']) === '/tool sms inbox remove numbers=*1,*1A', 'removeScript');
$check(InboxOutput::removeScript(['*1', '*1']) === '/tool sms inbox remove numbers=*1', 'removeScript bez duplicit');
$expectException(fn() => InboxOutput::removeScript(['*1; /system reboot']), \InvalidArgumentException::class, 'removeScript odmítne cizí příkaz');
$expectException(fn() => InboxOutput::removeScript(['*1a']), \InvalidArgumentException::class, 'removeScript odmítne malá písmena');
$expectException(fn() => InboxOutput::removeScript([]), \InvalidArgumentException::class, 'removeScript odmítne prázdný seznam');


// čas přijetí: RouterOS v6, v7, se zónou, neznámý formát
$ts = static fn(string $value): ?string => InboxOutput::parseTimestamp($value)?->format('Y-m-d H:i:s');
$check($ts('nov/23/2026 10:15:02') === '2026-11-23 10:15:02', 'čas RouterOS v6');
$check($ts('2026-11-23 11:00:00') === '2026-11-23 11:00:00', 'čas RouterOS v7');
$check($ts('2026-11-23 11:00:00 GMT +1') === '2026-11-23 11:00:00', 'čas s GMT');
$check($ts('2026-11-25 09:50:38+01:00') === '2026-11-25 09:50:38', 'čas s posunem');
$check($ts('vcera odpoledne') === null, 'neznámý formát');
$check($ts('2026-13-45 99:00:00') === null, 'neplatné datum');


// skript pro čtení: jeden řádek (SSH exec), končí značkou konce výpisu s nonce
$script = InboxOutput::readScript($n);
$check(!\str_contains($script, "\n"), 'skript je jeden řádek');
$check(\str_contains($script, '/tool sms inbox find'), 'skript čte inbox');
$check(\str_contains($script, $eom), 'skript ukončí zprávu značkou s nonce');
$check(\str_ends_with($script, ":put \"{$end}\""), 'skript končí značkou konce výpisu');


// readInbox/removeFromInbox přes SSH: nedostupný router, neplatné id se odmítne ještě před spojením
$sender = new MikrotikSmsSender('127.0.0.1', 'user', 'pass', null, 2);
$expectException(fn() => $sender->readInbox(1), ConnectionException::class, 'readInbox: nedostupný router → ConnectionException');
$expectException(fn() => $sender->readInbox(0), \InvalidArgumentException::class, 'readInbox: neplatný port');
$expectException(fn() => $sender->removeFromInbox(1, ['*1 x']), \InvalidArgumentException::class, 'removeFromInbox: neplatné id před spojením');
$expectException(fn() => $sender->removeFromInbox(1, ['*1']), ConnectionException::class, 'removeFromInbox: nedostupný router → ConnectionException');

echo $failures === 0 ? "\nVše OK\n" : "\nChyb: $failures\n";
exit($failures === 0 ? 0 : 1);
