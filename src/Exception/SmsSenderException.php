<?php
declare(strict_types=1);

namespace Tomfz6\MikrotikSmsSender\Exception;

/**
 * Společný předek výjimek odesílače. Dědí z RuntimeException kvůli zpětné kompatibilitě s 1.0.
 */
abstract class SmsSenderException extends \RuntimeException
{
}
