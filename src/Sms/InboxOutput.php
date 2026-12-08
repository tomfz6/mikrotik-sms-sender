<?php
declare(strict_types=1);

namespace Tomfz6\MikrotikSmsSender\Sms;

/**
 * Skript pro RouterOS, který vypíše inbox SMS, a čtení jeho výstupu. Bez SSH.
 *
 * Každá SMS je blok řádků se značkami (#ID#, #PHONE#, #TS#, #MSG#, konec zprávy). Text SMS RouterOS vypíše
 * bez escapování a může mít víc řádků, proto zprávu ukončí až řádek se značkou konce. Značky začátku a konce
 * výpisu a konce zprávy obsahují náhodný nonce, nový pro každé čtení. Text SMS je tak nemůže napodobit
 * a cizí SMS nemůže rozbít výpis ani podvrhnout záznam. Začátek a konec výpisu odliší kompletní výpis
 * od chybové hlášky RouterOS (syntax error, chybějící oprávnění, přerušené spojení).
 *
 * Skript neobsahuje žádný vstup zvenku (nonce je hex z random_bytes). Do příkazu remove jdou jen interní id
 * RouterOS ověřená regulárním výrazem.
 */
final class InboxOutput
{
    /** interní id položky RouterOS (*1, *1A …) */
    private const IdPattern = '/^\*[0-9A-F]+$/D';

    private const NoncePattern = '/^[0-9a-f]{16,64}$/D';

    /**
     * Nový nonce pro jedno čtení (readScript() + parse()).
     */
    public static function nonce(): string
    {
        return \bin2hex(\random_bytes(12));
    }

    /**
     * Jednořádkový skript (SSH exec), který vypíše stav příjmu a celý inbox mezi značkami.
     */
    public static function readScript(string $nonce): string
    {
        self::checkNonce($nonce);

        return ':put "' . self::begin($nonce) . '"; '
            . ':put ("#RX#" . [/tool sms get receive-enabled]); '
            . ':foreach i in=[/tool sms inbox find] do={ '
            . ':put ("#ID#" . $i); '
            . ':put ("#PHONE#" . [/tool sms inbox get $i phone]); '
            . ':put ("#TS#" . [/tool sms inbox get $i timestamp]); '
            . ':put ("#MSG#" . [/tool sms inbox get $i message]); '
            . ':put "' . self::endOfMessage($nonce) . '" }; '
            . ':put "' . self::end($nonce) . '"';
    }

    /**
     * Příkaz pro smazání SMS z inboxu.
     *
     * @param list<string> $ids  interní id z parse()
     * @throws \InvalidArgumentException  prázdný seznam nebo id, které není interní id RouterOS
     */
    public static function removeScript(array $ids): string
    {
        if ($ids === []) {
            throw new \InvalidArgumentException('No SMS ids to remove.');
        }

        foreach ($ids as $id) {
            if (!\preg_match(self::IdPattern, $id)) {
                throw new \InvalidArgumentException("Invalid RouterOS SMS id '{$id}'.");
            }
        }

        return '/tool sms inbox remove numbers=' . \implode(',', \array_values(\array_unique($ids)));
    }

    /**
     * @param string $nonce  stejný nonce, se kterým vznikl readScript()
     * @throws \RuntimeException  výstup není kompletní výpis (chyba RouterOS, useknuté spojení)
     */
    public static function parse(string $output, string $nonce): Inbox
    {
        self::checkNonce($nonce);
        $lines = \preg_split('/\r\n|\r|\n/', $output) ?: [];
        $trimmed = \array_map('trim', $lines);
        $begin = \array_search(self::begin($nonce), $trimmed, true);
        $end = \array_search(self::end($nonce), $trimmed, true);
        if ($begin === false || $end === false || $end < $begin) {
            throw new \RuntimeException('RouterOS did not return the inbox listing: ' . self::excerpt($output));
        }

        $endOfMessage = self::endOfMessage($nonce);
        $receiveEnabled = null;
        $messages = [];
        $current = null;
        $inMessage = false;

        foreach (\array_slice($lines, $begin + 1, $end - $begin - 1) as $line) {
            if ($inMessage && $current !== null) {
                if (\trim($line) === $endOfMessage) {
                    $messages[] = self::message($current);
                    $current = null;
                    $inMessage = false;
                } else {
                    $current['message'] .= "\n" . $line;
                }
                continue;
            }

            if (\str_starts_with($line, '#RX#')) {
                $value = \strtolower(\trim(\substr($line, 4)));
                $receiveEnabled = match (true) {
                    \in_array($value, ['true', 'yes'], true) => true,
                    \in_array($value, ['false', 'no'], true) => false,
                    default => null,
                };
            } elseif ($current === null && \str_starts_with($line, '#ID#')) {
                $current = ['id' => \trim(\substr($line, 4)), 'phone' => '', 'timestamp' => '', 'message' => ''];
            } elseif ($current !== null && \str_starts_with($line, '#PHONE#')) {
                $current['phone'] = \trim(\substr($line, 7));
            } elseif ($current !== null && \str_starts_with($line, '#TS#')) {
                $current['timestamp'] = \trim(\substr($line, 4));
            } elseif ($current !== null && \str_starts_with($line, '#MSG#')) {
                $current['message'] = \substr($line, 5);
                $inMessage = true;
            } elseif ($current !== null && \str_starts_with($line, '#ID#')) {
                throw new \RuntimeException("Unterminated SMS record {$current['id']} in the inbox listing.");
            } elseif (\trim($line) !== '') {
                throw new \RuntimeException('Unexpected line in the inbox listing: ' . self::excerpt($line));
            }
        }

        if ($current !== null) {
            throw new \RuntimeException("Unterminated SMS record {$current['id']} in the inbox listing.");
        }

        return new Inbox($receiveEnabled, $messages);
    }

    /**
     * Čas přijetí z RouterOS: v6 „nov/23/2026 10:15:00“, v7.10+ „2026-11-23 10:15:00“, někdy s připojenou
     * zónou („… GMT +1“, „…+01:00“). Čas se bere jako místní, zóna se zahodí. Neznámý formát = null.
     */
    public static function parseTimestamp(string $timestamp): ?\DateTimeImmutable
    {
        $value = \trim((string) \preg_replace('/(\s+(GMT|UTC).*|[+-]\d{2}:?\d{2})$/i', '', \trim($timestamp)));
        foreach (['!Y-m-d H:i:s', '!M/d/Y H:i:s'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, \ucfirst(\strtolower($value)));
            $errors = \DateTimeImmutable::getLastErrors();
            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $date;
            }
        }

        return null;
    }

    private static function begin(string $nonce): string
    {
        return "#SMS-BEGIN-{$nonce}#";
    }

    private static function end(string $nonce): string
    {
        return "#SMS-END-{$nonce}#";
    }

    private static function endOfMessage(string $nonce): string
    {
        return "#EOM-{$nonce}#";
    }

    private static function checkNonce(string $nonce): void
    {
        if (!\preg_match(self::NoncePattern, $nonce)) {
            throw new \InvalidArgumentException('Nonce must be 16-64 lowercase hex characters, use InboxOutput::nonce().');
        }
    }

    /**
     * @param array{id: string, phone: string, timestamp: string, message: string} $row
     */
    private static function message(array $row): InboxMessage
    {
        if (!\preg_match(self::IdPattern, $row['id'])) {
            throw new \RuntimeException('Invalid SMS id in the inbox listing: ' . self::excerpt($row['id']));
        }

        return new InboxMessage(
            $row['id'],
            self::utf8($row['phone']),
            self::utf8($row['timestamp']),
            self::utf8(\rtrim($row['message'], "\r\n")),
        );
    }

    /**
     * Kódování diakritiky ve výpisu RouterOS není zaručené. Neplatné UTF-8 se nahradí, aby neshodilo zápis do DB.
     */
    private static function utf8(string $value): string
    {
        return \mb_check_encoding($value, 'UTF-8') ? $value : \mb_scrub($value, 'UTF-8');
    }

    private static function excerpt(string $text): string
    {
        $text = \trim(self::utf8($text));
        return $text === '' ? '(empty output)' : \mb_substr($text, 0, 200);
    }
}
