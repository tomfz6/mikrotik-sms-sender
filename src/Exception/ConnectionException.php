<?php
declare(strict_types=1);

namespace Tomfz6\MikrotikSmsSender\Exception;

/**
 * Spojení nebo přihlášení k routeru selhalo, příkaz se nespustil. SMS určitě neodešla,
 * je bezpečné zkusit jinou bránu.
 */
final class ConnectionException extends SmsSenderException
{
}
