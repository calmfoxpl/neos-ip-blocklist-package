# Neos IP Blocklist Package

[![Build](https://github.com/calmfoxpl/neos-ip-blocklist-package/actions/workflows/build.yml/badge.svg)](https://github.com/calmfoxpl/neos-ip-blocklist-package/actions/workflows/build.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

[English](README.md) | **Polski**

Blokada adresów IP dla Neos CMS: adresy i sieci blokowane ręcznie w panelu oraz automatycznie po powtarzających się nieudanych logowaniach, z listą adresów dozwolonych i blokadami, które kończą się same.

## Funkcje

- **Automatyczna blokada po nieudanych logowaniach.** Pięć błędnych haseł z jednego adresu w ciągu piętnastu minut blokuje ten adres (obie liczby można zmienić). Obserwowany jest każdy dostawca uwierzytelniania: panel Neos i każde logowanie po stronie serwisu.
- **Blokady, które rosną.** Pierwsza trwa godzinę, bo pierwszy raz to zwykle ktoś, kto zapomniał hasła. Adres, który wraca i robi to ponownie w ciągu trzydziestu dni, dostaje dobę, potem tydzień. Kolejne kroki są ustawieniem, a ostatni może być bezterminowy.
- **Dwa zakresy.** Blokada obejmuje całą stronę albo tylko logowanie i panel. Drugi zakres jest domyślny dla blokad automatycznych: jeden adres to często całe biuro, szkoła albo sieć komórkowa, a jedna osoba zgadująca hasła nie jest powodem, by ukrywać publiczną stronę przed resztą.
- **Lista dozwolonych, która zawsze wygrywa.** Adres dozwolony nigdy nie zostanie zablokowany: ani przez stronę po nieudanych logowaniach, ani przez szerszą blokadę dodaną później. Warto wpisać tam adres biura.
- **IPv4 i IPv6, pojedyncze adresy i sieci w zapisie CIDR.** Klient IPv6 ma do dyspozycji całą sieć adresów, więc nieudane logowania są liczone, a blokada nakładana, dla sieci /64 (do zmiany w ustawieniach).
- **Odmowa wcześnie i tanio.** Zablokowane żądanie dostaje odpowiedź, zanim wystartuje sesja i routing, na podstawie kopii listy w cache. Samo logowanie też jest odrzucane, gdziekolwiek jest jego formularz, więc zgadywanie z zablokowanego adresu nic nie mówi zgadującemu, nawet gdy hasło było poprawne.
- **Administracja → Blokada adresów IP:** co jest zablokowane i do kiedy, co jest dozwolone, skąd przychodzą błędne hasła i jakie nazwy użytkownika próbowano, zakończone blokady oraz formularz dodawania adresu. Blokadę zdejmuje się jednym kliknięciem.
- **Trudno odciąć samego siebie.** Panel odmawia blokady obejmującej adres, z którego właśnie korzystasz. Adresy prywatne i loopback nigdy nie są blokowane automatycznie. Moduł pokazuje adres, pod którym strona Cię widzi, i ostrzega, gdy jest to adres prywatny. Drogą powrotu jest `./flow ipblocklist:unblock`, a `enabled: false` wyłącza wszystko.
- **Nic nie opuszcza serwera.** Żadnych usług zewnętrznych ani list reputacji. Zapisywana jest próbowana nazwa użytkownika, hasło nigdy, a nieudane logowania są usuwane po trzydziestu dniach.
- **Tłumaczenia:** angielskie i polskie, dla modułu i dla strony, którą widzi zablokowany odwiedzający.

## Zrzuty ekranu

Interfejs jest dostępny po polsku i po angielsku; zrzuty pokazują wersję angielską.

![Moduł blokady adresów IP](docs/screenshots/blocklist.png)

*Administracja → Blokada adresów IP: ustawienia blokowania automatycznego, adres, pod którym strona Cię widzi, formularz dodawania adresu i aktualnie zablokowane adresy.*

![Nieudane logowania](docs/screenshots/failed-sign-ins.png)

*Nieudane logowania według adresu: ile ich było, jakie nazwy użytkownika próbowano i co lista mówi teraz o danym adresie.*

![Strona widoczna dla zablokowanego odwiedzającego](docs/screenshots/blocked-page.png)

*To widzi odwiedzający po zbyt wielu błędnych hasłach. Publiczne strony pozostają otwarte.*

## Wymagania

| | Wersja |
|---|---|
| Neos | 8.3, 9.x |
| PHP | 8.2, 8.3, 8.4 |
| Baza danych | MySQL / MariaDB lub PostgreSQL |

Przetestowano na Neos 8.4 (PHP 8.2) i Neos 9.1 (PHP 8.3), w obu przypadkach z MariaDB.

## Instalacja

```bash
composer require calmfox/neos-ip-blocklist-package

./flow doctrine:migrate
./flow flow:cache:flush
```

Migracja dodaje dwie tabele: `calmfox_ipblocklist_entry` i `calmfox_ipblocklist_attempt`.

Moduł pojawia się w *Administracja → Blokada adresów IP* i jest dostępny dla administratorów.

Opcjonalnie dodaj sprzątanie do crona, raz dziennie. Pakiet sprząta też sam przy każdej nałożonej blokadzie, więc ma to znaczenie głównie na stronie, która rzadko jest atakowana:

```bash
./flow ipblocklist:prune
```

## Za proxy lub load balancerem: przeczytaj najpierw to

Pakiet blokuje adres, który Flow podaje dla żądania. Za reverse proxy, load balancerem lub CDN-em każde połączenie przychodzi z proxy, a Flow czyta nagłówki przekazujące adres tylko od tych proxy, którym kazano mu ufać:

```yaml
Neos:
  Flow:
    http:
      trustedProxies:
        proxies:
          - '192.0.2.10'
```

(albo zmienna środowiskowa `FLOW_HTTP_TRUSTED_PROXIES`). Bez tego każdy odwiedzający ma adres proxy. Pakiet chroni przed najgorszym skutkiem: adresy prywatne i loopback nigdy nie są blokowane automatycznie, a moduł pokazuje adres, pod którym strona Cię widzi, z ostrzeżeniem, gdy jest to adres prywatny. Po instalacji otwórz moduł i porównaj ten adres ze swoim prawdziwym.

Pakiet sam nigdy nie czyta `X-Forwarded-For`. Blokadę, która wierzyłaby temu nagłówkowi od kogokolwiek, dałoby się obejść albo obrócić przeciwko własnemu biuru, po prostu go wysyłając.

## Ustawienia

Wartości domyślne, do nadpisania w `Configuration/Settings.yaml` pakietu strony:

```yaml
Calmfox:
  IpBlocklist:
    enabled: true
    automatic:
      enabled: true
      maximumAttempts: 5
      windowMinutes: 15
      # pierwsza blokada, druga, ... w minutach; 0 to blokada bezterminowa
      banMinutes: [60, 1440, 10080]
      memoryDays: 30
      # login: tylko logowanie i panel; site: wszystko
      scope: login
      ipv6Prefix: 64
      skipInternal: true
      # pusta lista: każdy dostawca uwierzytelniania
      providers: []
    # co odrzuca blokada o zakresie "login", jako prefiksy ścieżek
    protectedPaths:
      - neos
    attempts:
      keepDays: 30
```

Udane logowanie nie zeruje licznika nieudanych. Gdyby zerowało, każdy z jednym działającym kontem mógłby logować się pomiędzy próbami zgadnięcia cudzego hasła. Licznik opróżnia się sam, gdy minie okno czasowe.

## Wiersz poleceń

```bash
./flow ipblocklist:list
./flow ipblocklist:block 203.0.113.0/24 --minutes 1440 --scope login --note "skaner"
./flow ipblocklist:allow 198.51.100.20 --note "biuro"
./flow ipblocklist:unblock 203.0.113.7
./flow ipblocklist:prune
```

`unblock` zdejmuje każdą blokadę obejmującą dany adres, także zablokowaną sieć, do której należy, i zapomina jego nieudane logowania.

## Brak dostępu?

```bash
./flow ipblocklist:unblock <Twój adres>
```

Jeśli wiersz poleceń jest poza zasięgiem, ustaw `Calmfox.IpBlocklist.enabled: false` i wdróż zmianę. Dopóki pakiet jest wyłączony, nic nie jest odrzucane.

## Czego pakiet nie robi

- To nie jest firewall. Zablokowane żądanie nadal dociera do PHP, gdzie dostaje krótką stronę z odmową. Przed zalewem żądań blokuj na serwerze WWW lub w sieci.
- Lista jest trzymana w cache osobno na każdym serwerze WWW i odświeżana co najmniej raz na minutę. Zmiana zrobiona na jednym serwerze albo poleceniem uruchomionym w innym kontekście Flow dociera do pozostałych w ciągu tej minuty.
- Adres to nie osoba. Blokada nałożona na jednego odwiedzającego obejmuje wszystkich za tym samym adresem, dlatego blokady automatyczne domyślnie zostawiają publiczne strony otwarte.
- Nie wysyła e-maili o blokadach. Każda blokada automatyczna trafia do logu systemowego Flow.

## Dla innych pakietów

Pakiet z własnym rodzajem nieudanego logowania (na przykład błędny kod jednorazowy) może je zgłosić, a zostanie policzone jak błędne hasło:

```php
$offences->failedSignIn($address, $username, 'Vendor.Package:Provider');
```

gdzie `Calmfox\IpBlocklist\Service\Offences` jest wstrzyknięty, a `$address` to `Calmfox\IpBlocklist\Core\Net\Address` (`ClientAddress::current()` zwraca adres bieżącego żądania).

## Testy

```bash
phpunit -c phpunit.xml.dist
```

Testy obejmują rdzeń niezależny od frameworka oraz okablowanie pakietu i nie wymagają ani Neos, ani bazy danych.

## Licencja

MIT. Zobacz [LICENSE](LICENSE).
