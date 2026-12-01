# Changelog

Formát vychází z [Keep a Changelog](https://keepachangelog.com/cs/1.1.0/), verze podle [SemVer](https://semver.org/lang/cs/).

## [1.0.1] - 2026-12-01

### Security
- Telefonní číslo a text SMS se pro RouterOS escapují úplně: kromě `\` a `"` nově i `$`, `?`, konce řádků
  a tabulátory, ostatní řídicí znaky se odstraní. Dřív mohl text SMS jako `$[/system reboot]` spustit příkaz na routeru.

### Added
- Veřejná metoda `MikrotikSmsSender::quote()` a test `tests/quote-test.php`.

## [1.0.0]
- První verze: odeslání SMS přes SSH (`/tool sms send`), přihlášení heslem nebo klíčem, Nette DI extension.
