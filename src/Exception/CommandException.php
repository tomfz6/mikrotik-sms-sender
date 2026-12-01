<?php
declare(strict_types=1);

namespace Tomfz6\MikrotikSmsSender\Exception;

/**
 * RouterOS vrátil chybu (např. modem není připravený). SMS neodešla.
 */
final class CommandException extends SmsSenderException
{
}
