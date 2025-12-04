# Mikrotik SMS Sender (for Nette)

Lehký odesílač SMS přes **Mikrotik RouterOS** (SSH) s přihlášením **heslem** nebo **privátním klíčem**.  
Vendor: `tomfz6/mikrotik-sms-sender`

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

## Vývoj

### Spuštění testů

```bash
composer install
vendor/bin/phpunit
```

Testy jsou napsány pomocí PHPUnit 10 a pokrývají:
- Validaci konstruktoru `MikrotikSmsSender` (password XOR privateKeyPath)
- Konfiguraci a registraci služby v Nette DI
- Mapování gateway na porty
