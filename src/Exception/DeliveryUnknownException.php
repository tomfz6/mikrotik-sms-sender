<?php
declare(strict_types=1);

namespace Tomfz6\MikrotikSmsSender\Exception;

/**
 * Příkaz se spustil, ale spojení spadlo nebo vypršel čas dřív, než router odpověděl.
 * SMS mohla odejít. Automatické odeslání jinou bránou může způsobit duplicitu.
 */
final class DeliveryUnknownException extends SmsSenderException
{
}
