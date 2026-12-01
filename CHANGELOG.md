# Changelog

Formát vychází z [Keep a Changelog](https://keepachangelog.com/cs/1.1.0/), verze podle [SemVer](https://semver.org/lang/cs/).

## [1.1.0] - 2026-12-01

### Added
- `MikrotikSmsSender::sendToPort()`: odeslání přes libovolný SSH port, tedy libovolný počet MikroTiků.
- Výjimky `ConnectionException` (SMS neodešla), `CommandException` (RouterOS vrátil chybu)
  a `DeliveryUnknownException` (SMS mohla odejít). Všechny dědí z `RuntimeException`.
- Test `tests/sender-test.php`.

### Changed
- Detekce vypršení času při čekání na RouterOS (dřív se tvářilo jako úspěch).

### Security
- Název LTE rozhraní se ověřuje (jen písmena, číslice, `_ . -`), protože jde do příkazu bez uvozovek.

## [1.0.1] - 2026-12-01

### Security
- Telefonní číslo a text SMS se pro RouterOS escapují úplně: kromě `\` a `"` nově i `$`, `?`, konce řádků
  a tabulátory, ostatní řídicí znaky se odstraní. Dřív mohl text SMS jako `$[/system reboot]` spustit příkaz na routeru.

### Added
- Veřejná metoda `MikrotikSmsSender::quote()` a test `tests/quote-test.php`.

## [1.0.0]
- První verze: odeslání SMS přes SSH (`/tool sms send`), přihlášení heslem nebo klíčem, Nette DI extension.
