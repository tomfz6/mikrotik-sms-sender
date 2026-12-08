<?php
declare(strict_types=1);

namespace Tomfz6\MikrotikSmsSender\Sms;

/**
 * Jedna SMS z inboxu RouterOS (/tool sms inbox).
 */
final class InboxMessage
{
    public function __construct(
        /** interní id položky v routeru (*1, *1A …), platí jen do smazání */
        public readonly string $id,
        /** číslo odesílatele tak, jak ho vypsal RouterOS */
        public readonly string $phone,
        /** čas přijetí tak, jak ho vypsal RouterOS (formát se liší podle verze) */
        public readonly string $timestamp,
        public readonly string $message,
    ) {
    }

    /**
     * Čas přijetí jako místní čas, null = neznámý formát (viz InboxOutput::parseTimestamp()).
     */
    public function receivedAt(): ?\DateTimeImmutable
    {
        return InboxOutput::parseTimestamp($this->timestamp);
    }

    /**
     * Otisk SMS. Stejná SMS přečtená znovu (smazání z routeru selhalo, dvě čtení zároveň)
     * má stejný otisk, takže ji aplikace neuloží dvakrát. Stejná SMS na jiné bráně je jiný záznam.
     */
    public function hash(string $gateway): string
    {
        return \sha1(\implode("\0", [$gateway, $this->phone, $this->timestamp, $this->message]));
    }
}
