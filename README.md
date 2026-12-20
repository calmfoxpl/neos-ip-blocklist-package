# Neos IP Blocklist Package

[![Build](https://github.com/calmfoxpl/neos-ip-blocklist-package/actions/workflows/build.yml/badge.svg)](https://github.com/calmfoxpl/neos-ip-blocklist-package/actions/workflows/build.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

**English** | [Polski](README.pl.md)

An IP blocklist for Neos CMS: addresses and networks blocked by hand in the backend, and automatically after repeated failed sign-ins, with an allowlist and blocks that end on their own.

## Features

- **Automatic blocking after failed sign-ins.** Five wrong passwords from one address within fifteen minutes block it (both numbers configurable). Every authentication provider is watched, the Neos backend and any frontend sign-in alike.
- **Blocks that grow.** The first block lasts an hour, because the first offender is usually somebody who forgot a password. An address that comes back and does it again within thirty days gets a day, then a week. The steps are a setting, and the last one can be "never ends".
- **Two scopes.** A block covers either the whole site, or only signing in and the backend. The second is the default for automatic blocks: one address is often a whole office, school or mobile network, and one person guessing passwords is no reason to hide the public site from the rest.
- **An allowlist that always wins.** An allowed address is never blocked, neither by the site after failed sign-ins nor by a wider block added later. Put the office address there.
- **IPv4 and IPv6, single addresses and CIDR networks.** An IPv6 customer has a whole network to pick addresses from, so failures are counted, and the block is set, for the /64 (configurable).
- **Refused early and cheaply.** A blocked request is answered before a session is started or a route is looked up, from a cached copy of the list. The sign-in itself is refused too, wherever its form is, so guessing from a blocked address tells the guesser nothing, not even when the password was right.
- **Administration → IP blocklist:** what is blocked and until when, what is allowed, where the wrong passwords come from and which user names were tried, the blocks that have ended, and a form to add an address. A block can be lifted with one click.
- **Hard to lock yourself out.** The backend refuses a block that covers the address you are using. Private and loopback addresses are never blocked automatically. The module shows the address the site sees you under and warns when it is a private one. `./flow ipblocklist:unblock` is the way back in, and `enabled: false` switches everything off.
- **Nothing leaves the server.** No third-party service, no reputation lists. The user name that was tried is stored, the password never, and failed sign-ins are deleted after thirty days.
- **Translations:** English and Polish, for the module and for the page a blocked visitor sees.

## Screenshots

![The blocklist module](docs/screenshots/blocklist.png)

*Administration → IP blocklist: how automatic blocking is set, the address the site sees you under, the form that adds an address, and what is blocked now.*

![Failed sign-ins](docs/screenshots/failed-sign-ins.png)

*Failed sign-ins by address: how many, which user names were tried, and what the list says about the address now.*

![The page a blocked visitor sees](docs/screenshots/blocked-page.png)

*What a visitor sees after too many wrong passwords. The public pages stay open.*

## Requirements

| | Version |
|---|---|
| Neos | 8.3, 9.x |
| PHP | 8.2, 8.3, 8.4 |
| Database | MySQL / MariaDB or PostgreSQL |

Tested on Neos 8.4 (PHP 8.2) and Neos 9.1 (PHP 8.3), both on MariaDB.

## Installation

```bash
composer require calmfox/neos-ip-blocklist-package

./flow doctrine:migrate
./flow flow:cache:flush
```

The migration adds two tables: `calmfox_ipblocklist_entry` and `calmfox_ipblocklist_attempt`.

The module appears under *Administration → IP blocklist*, for administrators.

Optionally put the clean-up in cron, daily. The package also cleans up whenever it blocks an address, so this matters most on a site that is rarely attacked:

```bash
./flow ipblocklist:prune
```

## Behind a proxy or a load balancer: read this first

The package blocks the address Flow reports for a request. Behind a reverse proxy, a load balancer or a CDN, every connection comes from the proxy, and Flow only looks at the forwarding headers of proxies it has been told to trust:

```yaml
Neos:
  Flow:
    http:
      trustedProxies:
        proxies:
          - '192.0.2.10'
```

(or the `FLOW_HTTP_TRUSTED_PROXIES` environment variable). Without it every visitor has the proxy's address. The package guards against the worst outcome: private and loopback addresses are never blocked automatically, and the module shows the address the site sees you under, with a warning when it is a private one. Open the module once after installing and compare that address with your real one.

The package never reads `X-Forwarded-For` itself. A blocklist that believed that header from anybody could be walked around, or turned against your own office, by sending one.

## Settings

The defaults, in `Configuration/Settings.yaml` of your site package:

```yaml
Calmfox:
  IpBlocklist:
    enabled: true
    automatic:
      enabled: true
      maximumAttempts: 5
      windowMinutes: 15
      # the first block, the second, ... in minutes; 0 never ends
      banMinutes: [60, 1440, 10080]
      memoryDays: 30
      # login: signing in and the backend only; site: everything
      scope: login
      ipv6Prefix: 64
      skipInternal: true
      # empty: every authentication provider
      providers: []
    # what a block of scope "login" refuses, as path prefixes
    protectedPaths:
      - neos
    attempts:
      keepDays: 30
```

A successful sign-in does not reset the count of failures. If it did, anybody with one working account could sign in between guesses at somebody else's. The count empties on its own when the window has passed.

## Command line

```bash
./flow ipblocklist:list
./flow ipblocklist:block 203.0.113.0/24 --minutes 1440 --scope login --note "scanner"
./flow ipblocklist:allow 198.51.100.20 --note "office"
./flow ipblocklist:unblock 203.0.113.7
./flow ipblocklist:prune
```

`unblock` lifts every block that covers the address, including a blocked network it belongs to, and forgets its failed sign-ins.

## Locked out?

```bash
./flow ipblocklist:unblock <your address>
```

If the command line is out of reach, set `Calmfox.IpBlocklist.enabled: false` and deploy; nothing is refused while it is off.

## What it does not do

- It is not a firewall. A blocked request still reaches PHP, where it is answered with a short page. Against a flood, block at the web server or the network.
- The list is cached per web server and refreshed at least once a minute. A change made on one server, or with a command run in another Flow context, reaches the others within that minute.
- An address is not a person. A block set for one visitor covers everybody behind the same address, which is why automatic blocks leave the public pages open by default.
- It does not send e-mails about blocks. Each automatic block is written to Flow's system log.

## For other packages

A package with its own kind of failed sign-in (a wrong one-time code, say) can report it and have it counted like a wrong password:

```php
$offences->failedSignIn($address, $username, 'Vendor.Package:Provider');
```

with `Calmfox\IpBlocklist\Service\Offences` injected and `$address` a `Calmfox\IpBlocklist\Core\Net\Address` (`ClientAddress::current()` gives the one of the current request).

## Tests

```bash
phpunit -c phpunit.xml.dist
```

The tests cover the framework-free core and the package's wiring, and need neither Neos nor a database.

## License

MIT. See [LICENSE](LICENSE).
