# Mikrotik SMS Sender (for Nette)

Lehký odesílač SMS přes **Mikrotik RouterOS** (SSH) s přihlášením **heslem** nebo **privátním klíčem**.  
Vendor: `tomfz6/mikrotik-sms-sender`

## Bezpečnost

Telefonní číslo i text SMS se před vložením do příkazu RouterOS escapují metodou `MikrotikSmsSender::quote()`
(`\ " $ ?`, konce řádků a tabulátory; ostatní řídicí znaky se odstraní). RouterOS uvnitř uvozovek vyhodnocuje
`$proměnné` a `$[příkazy]`, verze 1.0.0 proto mohla textem SMS spustit příkaz na routeru. Používejte ≥ 1.0.1.

Test: `php tests/quote-test.php`

## Instalace

composer require tomfz6/mikrotik-sms-sender

## Example konfigurace v Nette

```neon
extensions:
sms: Tomfz6\MikrotikSmsSender\DI\SmsExtension

sms:
host: 11.11.11.11.
username: LoginName
password: %env(SMS_PASS)%
timeout: 10
# privateKey: %env(SMS_PRIVATE_KEY)%  # alternativně k heslu
# privateKeyPassphrase: %env(SMS_PRIVATE_KEY_PASSPHRASE)%
```

## Použití v presenteru

```php<?php
namespace App\Presenters;
use Tomfz6\MikrotikSmsSender\Sms\MikrotikSmsSender;

final class SmsPresenter extends Nette\Application\UI\Presenter
{
public function __construct(
private readonly MikrotikSmsSender $sms,
) { parent::__construct(); }

    public function actionSend(): void
    {
        $this->sms->send('+420123456', 'Test', MikrotikSmsSender::Gateway1, 'lte');
        $this->sendText('OK');
    }
}
```