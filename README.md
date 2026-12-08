# Mikrotik SMS Sender (for Nette)

Lehký odesílač SMS přes **Mikrotik RouterOS** (SSH) s přihlášením **heslem** nebo **privátním klíčem**.  
Vendor: `tomfz6/mikrotik-sms-sender`

## Bezpečnost

Telefonní číslo i text SMS se před vložením do příkazu RouterOS escapují metodou `MikrotikSmsSender::quote()`
(`\ " $ ?`, konce řádků a tabulátory; ostatní řídicí znaky se odstraní). RouterOS uvnitř uvozovek vyhodnocuje
`$proměnné` a `$[příkazy]`, verze 1.0.0 proto mohla textem SMS spustit příkaz na routeru. Používejte ≥ 1.0.1.

Test: `php tests/quote-test.php`, `php tests/sender-test.php` a `php tests/inbox-test.php`

## Libovolný port a výjimky (od 1.1.0)

`sendToPort()` pošle SMS přes libovolný SSH port hostu, takže lze použít víc než dva MikroTiky:

```php
$sender->sendToPort(35824, '+420777123456', 'Text', 'lte');
```

`send()` i `sendToPort()` vyhazují výjimky, podle kterých lze bezpečně rozhodnout o dalším postupu
(všechny dědí z `RuntimeException`, stávající `catch` funguje dál):

| Výjimka | Význam |
|---------|--------|
| `Exception\ConnectionException` | spojení nebo přihlášení selhalo, SMS určitě neodešla, lze zkusit jinou bránu |
| `Exception\CommandException` | RouterOS vrátil chybu, SMS neodešla |
| `Exception\DeliveryUnknownException` | spojení spadlo nebo vypršel čas po spuštění příkazu, SMS mohla odejít (pozor na duplicitu) |

## Příjem SMS (od 1.2.0)

`readInbox()` přečte inbox routeru, `removeFromInbox()` smaže přečtené SMS. Nejdřív SMS uložte, pak smažte:

```php
$inbox = $sender->readInbox(35822);
foreach ($inbox->messages as $sms) {
    // $sms->phone, $sms->message, $sms->receivedAt(), $sms->hash('mikrotik1') pro kontrolu duplicit
}
if ($inbox->messages !== []) {
    $sender->removeFromInbox(35822, array_map(fn($sms) => $sms->id, $inbox->messages));
}
```

Na routeru musí být zapnutý příjem (`/tool sms set receive-enabled=yes port=lte`) a uživatel potřebuje
policy `read` a pro mazání `write`. `$inbox->receiveEnabled` hlásí stav příjmu (null = neznámý).
Obě metody vyhazují `ConnectionException` (spojení) nebo `CommandException` (chyba RouterOS, neúplný výpis).

Test: `php tests/inbox-test.php`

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