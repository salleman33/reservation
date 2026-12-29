# Reservation

[![Continuous integration](https://github.com/salleman33/reservation/actions/workflows/continuous-integration.yml/badge.svg)](https://github.com/salleman33/reservation/actions/workflows/continuous-integration.yml)
[![Release](https://github.com/salleman33/reservation/actions/workflows/release.yml/badge.svg)](https://github.com/salleman33/reservation/actions/workflows/release.yml)

This plugin offers a different management of the material reservations :

- acknowledgment of items returns
- acknowledgment of gone items
- automatic extension of non-returned items
- sending mail to borrowers if the reservation has expired (manual or automatic)
- create your own categories of items

It also brings some simplified actions on bookings like :

- add a material to an existing reservation
- replace one material with another.

You can use the API to manage your items ! (look apirest.md for help)

## Description

The Reservation plugin offers a new feature to better manage reservations: Acknowledgment of returns.
This plugin is for managers of GLPI reservations / administrators. It offers them a synthetic vision of current and future reservation.
It allows to acquit the return of a material. If the reservation of a material is ended but the material has not been marked as returned, the reservation is extended automatically. Reservation whose return date has been exceeded will appear in red !

## How it works

### Availability filters

Administrators can enable group and status filters in the plugin configuration. Both are disabled by default, so existing searches remain unchanged. Administrators can select default statuses and choose no default groups, fixed groups, or the current user's groups. GLPI's recursive group memberships are included. A user with no groups has no group restriction.

The location filter is enabled by default and initially selects the current user's location. Administrators can disable it or choose no default, the current user's location, or multiple fixed locations. A user without a visible location has no location restriction. Defaults apply to the initial availability results.

Users can change or clear the defaults when searching; resetting the search restores them. Multiple values within one filter match any selected value; location, group and status filters are combined. A selected location or group also matches all its descendants. Group matching uses the item's assigned group, not its technical group.

For each filter, administrators can independently choose whether to discard or always include items whose field is empty, and whether to discard or always include item types that do not support the field. These settings default to discard. An item with only a technical group has no assigned group for this purpose; an item assigned to a different normal group is not empty. These settings apply only when the corresponding filter has a selection. The filters narrow the availability list but do not grant or restrict permissions, and do not change the API.

There are 2 automatic actions :

- checkReservations : it watchs reservations to automatically extends reservations, delay or cancel conflicted reservations, merge it if it's the same user. If check in is enabled, cancel the reservation if user did'nt checked in.
- sendMailLateReservations : it automatically sends mail to user with ended reservations (enable auto mode in the plugin configuration). **You have to create and use the notification "User Reservation Expired (plugin)" and a new notification template for it.**

Use the notification events :

- Reservation Conflict When Extended, new user (plugin) : when there is a conflict to extends a reservation. ##reservation.user## is the next user, ##reservation.otheruser## is the current user 
- Reservation Conflict When Extended, previous user (plugin) : when there is a conflict to extends a reservation. ##reservation.user## is the current user, ##reservation.otheruser## is the next user
- User Reservation Expired (plugin) : for automatic mode
- User Reservation Not Checkin (plugin) : when a reservation has not been check in
- User Reservation Checkin (plugin) : when a reservation is check in

**For automatic actions, consider increasing the limit number of actions that can be run at the same time (default is 2).**

## Development

PHPStan, PHPUnit and TwigCS come from GLPI: the plugin must be in the `plugins/reservation` folder of the GLPI **sources**, not of a release archive, whose development tools have been removed. PHP 8.3 or later, Composer, Node.js 24.11 or later, gettext and a MySQL or MariaDB server are required.

```bash
git clone --depth 1 -b 12.0.3 https://github.com/glpi-project/glpi.git
cd glpi
php bin/console dependencies install
php bin/console tools:locales:compile
git clone https://github.com/salleman33/reservation.git plugins/reservation
composer install -d plugins/reservation

# database used only by the tests
php bin/console database:install --env=testing --db-host=127.0.0.1 --db-name=glpi_test --db-user=glpi --db-password=glpi
php bin/console plugin:install --env=testing --username=glpi reservation
php bin/console plugin:activate --env=testing reservation
```

Then, in `plugins/reservation`:

| Command | |
|---|---|
| `composer lint` | PHP syntax |
| `composer test-lint` | coding style with PHP_CodeSniffer, `composer clean` fixes it |
| `composer phpcs-check` | coding style with PHP-CS-Fixer, `composer phpcs-fix` fixes it |
| `composer test-twig` | coding style of the templates |
| `composer test-stan` | static analysis with PHPStan |
| `composer test-unit` | unit tests of the `tests` folder |
| `composer test` | `test-lint`, `test-stan` and `test-unit` |

PHPStan runs at its strictest level (`max`), without any ignored error. Values read from the database, the session or a form have no known type: convert them with `PluginReservationValue`.

GitHub runs the same checks on each pull request, see `.github/workflows/continuous-integration.yml`.

 [![License: GPL v3](https://img.shields.io/badge/License-GPLv3-blue.svg)](https://www.gnu.org/licenses/gpl-3.0)
