# Changelog

All notable changes to this project are documented in this file. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.0.1] - 2026-12-20

### Changed

- Dates and states in the module's tables stay on one line, and the module is a little wider.

## [1.0.0] - 2026-12-20

### Added

- A list of blocked and allowed IP addresses and CIDR networks, IPv4 and IPv6, for Neos 8.3 and 9,
  with blocks that cover the whole site or only signing in and the backend, and an optional end.
- Automatic blocking after repeated failed sign-ins with any authentication provider, with blocks
  that get longer for an address that comes back, and IPv6 counted per network.
- A backend module under Administration: blocked, allowed, failed sign-ins and ended blocks, and a
  form to add an address.
- Safeguards against locking yourself out: no block of your own address, no automatic block of
  private addresses, and a warning when the site sees its visitors under a private address.
- Commands `ipblocklist:list`, `ipblocklist:block`, `ipblocklist:allow`, `ipblocklist:unblock` and
  `ipblocklist:prune`.
- English and Polish translations.
