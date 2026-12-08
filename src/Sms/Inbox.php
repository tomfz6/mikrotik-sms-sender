<?php
declare(strict_types=1);

namespace Tomfz6\MikrotikSmsSender\Sms;

/**
 * Obsah inboxu jednoho routeru.
 */
final class Inbox
{
    /**
     * @param list<InboxMessage> $messages
     */
    public function __construct(
        /** /tool sms receive-enabled, null = neznámá hodnota */
        public readonly ?bool $receiveEnabled,
        public readonly array $messages,
    ) {
    }
}
