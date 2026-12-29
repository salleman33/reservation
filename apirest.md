# PLUGIN RESERVATION REST API:  Documentation

## Summary

* [Usage](#usage)
* [Init Session](#init-session)
* [Kill Session](#kill-session)
* [Checkin Reservation](#checkin-reservation)
* [Checkout Reservation](#checkout-reservation)
* [Search Reservations](#search-reservations)
* [Search Available Items](#search-available-items)
* [Item Category](#item-category)
* [Current Reservation](#current-reservation)
* [Next Reservation](#next-reservation)
* [Current or Next Reservation](#current-or-next-reservation)
* [Today Reservation of a User](#today-reservation-of-a-user)

## Usage

This API relies on the REST API (v1) of GLPI: it must be enabled in `Setup > General > API`, with an API client that matches the IP address of the caller.

Except for [Init Session](#init-session), every request needs these headers:

* *Session-Token*: session var provided by [Init Session](#init-session), or by the `initSession` endpoint of the GLPI REST API. Mandatory.
* *App-Token*: authorization string provided by the GLPI API configuration. Mandatory if the API client has one.

The user needs the same rights on reservations as in the plugin pages:

* to read: read, make a reservation, create, update or delete;
* to checkin or checkout: create, update or delete. Read and make a reservation are enough if the access for users with these rights is enabled in the plugin configuration. By default, the reservations of other users also require the delete right: disable the option "Users can only checkin/out and edit their own reservations" of the plugin configuration to allow them.

Only the items of the entities that the user can access are returned.

Errors are returned as `["ERROR_CODE", "message"]`, with two exceptions:

* a wrong HTTP method returns a string: `"Use GET request !"` or `"Use PUT request !"`;
* a checkin or a checkout that fails returns the id of the reservation and the reason: `{"128": false, "message": "error in glpi !"}`. The HTTP code is then 404 for a checkin and 200 for a checkout, so check the value and not only the code.

The HTTP codes are:

* 400 (Bad Request): missing or invalid parameter, missing token, wrong HTTP method, unknown resource, disabled feature.
* 401 (Unauthorized): invalid credentials or session token.
* 403 (Forbidden): the user does not have the needed rights.
* 404 (Not Found): no matching reservation or item.
* 409 (Conflict): several reservations of the item match a checkout, which happens when one ends at the very moment when the next one begins. Nothing is changed.

## Init Session

* **URL**: plugins/reservation/apirest.php/initSession
* **Description**: Request a session token. Users with two-factor authentication must use the `initSession` endpoint of the GLPI REST API.
* **Method**: GET
* **Parameters**: (Headers)
  * *App-Token*: authorization string provided by the GLPI API configuration.
  * *Authorization*: `user_token` followed by the API token of the user, or `Basic` followed by the login and password encoded in base64, depending on what the GLPI API configuration allows. Mandatory.

Example usage (CURL):

```bash
$ curl -X GET \
-H 'Content-Type: application/json' \
-H "Authorization: user_token q56hqkniwot8wntb3z1qarka5atf365taaa2uyjrn" \
-H "App-Token: f7g3csp8mgatg5ebc5elnazakw20i9fyev1qopya7" \
'http://path/to/glpi/plugins/reservation/apirest.php/initSession'

< 200 OK
{"session_token": "aCsxanhMcVpPNTRIVG9O..."}
```

## Kill Session

* **URL**: plugins/reservation/apirest.php/killSession
* **Description**: Destroy the session identified by the session token.
* **Method**: GET

Example usage (CURL):

```bash
$ curl -X GET \
-H 'Content-Type: application/json' \
-H "Session-Token: aCsxanhMcVpPNTRIVG9O..." \
-H "App-Token: f7g3csp8mgatg5ebc5elnazakw20i9fyev1qopya7" \
'http://path/to/glpi/plugins/reservation/apirest.php/killSession'

< 200 OK
true
```

## Checkin Reservation

* **URL**: plugins/reservation/apirest.php/reservationItem/checkin/:id
* **Description**: Checkin the current reservation of an item, or the next one. The key of the response is the id of the reservation.
* **Method**: PUT
* **Parameters**: either at the end of the URL, or in the JSON payload
  * *id*: unique identifier of the **reservation item**. Mandatory. You can find it in the URL of the GLPI reservation page, example: https://localhost/front/reservation.php?reservationitems_id=41
* **Requires**: the checkin, enabled in the plugin configuration.

Example usage (CURL):

```bash
$ curl -X PUT \
-H 'Content-Type: application/json' \
-H "Session-Token: aCsxanhMcVpPNTRIVG9O..." \
-H "App-Token: f7g3csp8mgatg5ebc5elnazakw20i9fyev1qopya7" \
-d '{"input": {"id": 41}}' \
'http://path/to/glpi/plugins/reservation/apirest.php/reservationItem/checkin'

< 200 OK
{"128": true, "message": ""}
```

## Checkout Reservation

* **URL**: plugins/reservation/apirest.php/reservationItem/checkout/:id
* **Description**: Checkout the current reservation of an item. The key of the response is the id of the reservation.
* **Method**: PUT
* **Parameters**: either at the end of the URL, or in the JSON payload
  * *id*: unique identifier of the **reservation item**. Mandatory. You can find it in the URL of the GLPI reservation page, example: https://localhost/front/reservation.php?reservationitems_id=41

Example usage (CURL):

```bash
$ curl -X PUT \
-H 'Content-Type: application/json' \
-H "Session-Token: aCsxanhMcVpPNTRIVG9O..." \
-H "App-Token: f7g3csp8mgatg5ebc5elnazakw20i9fyev1qopya7" \
-d '{"input": {"id": 41}}' \
'http://path/to/glpi/plugins/reservation/apirest.php/reservationItem/checkout'

< 200 OK
{"128": true, "message": ""}
```

## Search Reservations

* **URL**: plugins/reservation/apirest.php/reservationItem/searchReservations
* **Description**: Get the items reserved by a user, for the reservations included in a period.
* **Method**: GET
* **Parameters**: (query string)
  * *begin*: begin date, with the `Y-m-d H:i:s` format (the time and the seconds are optional). Mandatory.
  * *end*: end date, with the `Y-m-d H:i:s` format (the time and the seconds are optional). Mandatory.
  * *user*: unique identifier of the user. Mandatory.

Example usage (CURL):

```bash
$ curl -X GET \
-H 'Content-Type: application/json' \
-H "Session-Token: aCsxanhMcVpPNTRIVG9O..." \
-H "App-Token: f7g3csp8mgatg5ebc5elnazakw20i9fyev1qopya7" \
'http://path/to/glpi/plugins/reservation/apirest.php/reservationItem/searchReservations?begin=2026-05-26%2014:04:14&end=2026-05-26%2019:59:14&user=2'

< 200 OK
[
  {
    "id": 6,
    "itemtype": "Computer",
    "entities_id": 0,
    "is_recursive": 0,
    "items_id": 5,
    "comment": null,
    "is_active": 1,
    "date_creation": "2026-05-20 09:12:00",
    "date_mod": "2026-05-20 09:12:00",
    "links": [
      {
        "rel": "Entity",
        "href": "http://path/to/glpi/api.php/v1/Entity/0"
      },
      {
        "rel": "Computer",
        "href": "http://path/to/glpi/api.php/v1/Computer/5"
      }
    ]
  }
]
```

## Search Available Items

* **URL**: plugins/reservation/apirest.php/reservationItem/searchReservationItems
* **Description**: Get the items available on a period, with their custom category.
* **Method**: GET
* **Parameters**: (query string)
  * *begin*: begin date, with the `Y-m-d H:i:s` format (the time and the seconds are optional). Mandatory.
  * *end*: end date, with the `Y-m-d H:i:s` format (the time and the seconds are optional). Mandatory.
* **Requires**: the custom categories, enabled in the plugin configuration.

Example usage (CURL):

```bash
$ curl -X GET \
-H 'Content-Type: application/json' \
-H "Session-Token: aCsxanhMcVpPNTRIVG9O..." \
-H "App-Token: f7g3csp8mgatg5ebc5elnazakw20i9fyev1qopya7" \
'http://path/to/glpi/plugins/reservation/apirest.php/reservationItem/searchReservationItems?begin=2026-05-26%2014:04:14&end=2026-05-26%2019:59:14'

< 200 OK
[
  {
    "id": 6,
    "itemtype": "Computer",
    "entities_id": 0,
    "is_recursive": 0,
    "items_id": 5,
    "comment": null,
    "is_active": 1,
    "date_creation": "2026-05-20 09:12:00",
    "date_mod": "2026-05-20 09:12:00",
    "category": {
      "id": 1,
      "name": "Laptops",
      "priority": 1
    },
    "links": [
      {
        "rel": "Entity",
        "href": "http://path/to/glpi/api.php/v1/Entity/0"
      },
      {
        "rel": "Computer",
        "href": "http://path/to/glpi/api.php/v1/Computer/5"
      }
    ]
  }
]
```

## Item Category

* **URL**: plugins/reservation/apirest.php/reservationItem/category/:id
* **Description**: Get the identifier of the custom category of an item.
* **Method**: GET
* **Parameters**: (URL)
  * *id*: unique identifier of the reservation item. Mandatory.
* **Requires**: the custom categories, enabled in the plugin configuration.

Example usage (CURL):

```bash
$ curl -X GET \
-H 'Content-Type: application/json' \
-H "Session-Token: aCsxanhMcVpPNTRIVG9O..." \
-H "App-Token: f7g3csp8mgatg5ebc5elnazakw20i9fyev1qopya7" \
'http://path/to/glpi/plugins/reservation/apirest.php/reservationItem/category/7'

< 200 OK
[1]
```

## Current Reservation

* **URL**: plugins/reservation/apirest.php/reservationItem/currentReservation/:id
* **Description**: Get the current reservation of an item.
* **Method**: GET
* **Parameters**: (URL)
  * *id*: unique identifier of the reservation item. Mandatory.

Example usage (CURL):

```bash
$ curl -X GET \
-H 'Content-Type: application/json' \
-H "Session-Token: aCsxanhMcVpPNTRIVG9O..." \
-H "App-Token: f7g3csp8mgatg5ebc5elnazakw20i9fyev1qopya7" \
'http://path/to/glpi/plugins/reservation/apirest.php/reservationItem/currentReservation/7'

< 200 OK
{
  "id": 11,
  "reservationitems_id": 7,
  "begin": "2026-05-26 14:04:14",
  "end": "2026-05-26 19:59:14",
  "users_id": 2,
  "comment": "",
  "group": 0,
  "date_creation": "2026-05-20 09:12:00",
  "date_mod": "2026-05-20 09:12:00",
  "links": [
    {
      "rel": "ReservationItem",
      "href": "http://path/to/glpi/api.php/v1/ReservationItem/7"
    },
    {
      "rel": "User",
      "href": "http://path/to/glpi/api.php/v1/User/2"
    }
  ]
}
```

## Next Reservation

* **URL**: plugins/reservation/apirest.php/reservationItem/nextReservation/:id
* **Description**: Get the next reservation of an item.
* **Method**: GET
* **Parameters**: (URL)
  * *id*: unique identifier of the reservation item. Mandatory.

Example usage (CURL):

```bash
$ curl -X GET \
-H 'Content-Type: application/json' \
-H "Session-Token: aCsxanhMcVpPNTRIVG9O..." \
-H "App-Token: f7g3csp8mgatg5ebc5elnazakw20i9fyev1qopya7" \
'http://path/to/glpi/plugins/reservation/apirest.php/reservationItem/nextReservation/7'

< 200 OK
{
  "id": 11,
  "reservationitems_id": 7,
  "begin": "2026-05-26 14:04:14",
  "end": "2026-05-26 19:59:14",
  "users_id": 2,
  "comment": "",
  "group": 0,
  "date_creation": "2026-05-20 09:12:00",
  "date_mod": "2026-05-20 09:12:00",
  "links": [
    {
      "rel": "ReservationItem",
      "href": "http://path/to/glpi/api.php/v1/ReservationItem/7"
    },
    {
      "rel": "User",
      "href": "http://path/to/glpi/api.php/v1/User/2"
    }
  ]
}
```

## Current or Next Reservation

* **URL**: plugins/reservation/apirest.php/reservationItem/currentOrNextReservation/:id
* **Description**: Get the current reservation of an item, or the next one.
* **Method**: GET
* **Parameters**: (URL)
  * *id*: unique identifier of the reservation item. Mandatory.

Example usage (CURL):

```bash
$ curl -X GET \
-H 'Content-Type: application/json' \
-H "Session-Token: aCsxanhMcVpPNTRIVG9O..." \
-H "App-Token: f7g3csp8mgatg5ebc5elnazakw20i9fyev1qopya7" \
'http://path/to/glpi/plugins/reservation/apirest.php/reservationItem/currentOrNextReservation/7'

< 200 OK
{
  "id": 11,
  "reservationitems_id": 7,
  "begin": "2026-05-26 14:04:14",
  "end": "2026-05-26 19:59:14",
  "users_id": 2,
  "comment": "",
  "group": 0,
  "date_creation": "2026-05-20 09:12:00",
  "date_mod": "2026-05-20 09:12:00",
  "links": [
    {
      "rel": "ReservationItem",
      "href": "http://path/to/glpi/api.php/v1/ReservationItem/7"
    },
    {
      "rel": "User",
      "href": "http://path/to/glpi/api.php/v1/User/2"
    }
  ]
}
```

## Today Reservation of a User

* **URL**: plugins/reservation/apirest.php/reservationItem/todayReservationOfUserId/:id
* **Description**: Get the first reservation of the day that a user has not checked in yet.
* **Method**: GET
* **Parameters**: (URL)
  * *id*: unique identifier of the user. Mandatory.

Example usage (CURL):

```bash
$ curl -X GET \
-H 'Content-Type: application/json' \
-H "Session-Token: aCsxanhMcVpPNTRIVG9O..." \
-H "App-Token: f7g3csp8mgatg5ebc5elnazakw20i9fyev1qopya7" \
'http://path/to/glpi/plugins/reservation/apirest.php/reservationItem/todayReservationOfUserId/2'

< 200 OK
{
  "id": 11,
  "reservationitems_id": 7,
  "begin": "2026-05-26 14:04:14",
  "end": "2026-05-26 19:59:14",
  "users_id": 2,
  "comment": "",
  "group": 0,
  "date_creation": "2026-05-20 09:12:00",
  "date_mod": "2026-05-20 09:12:00",
  "links": [
    {
      "rel": "ReservationItem",
      "href": "http://path/to/glpi/api.php/v1/ReservationItem/7"
    },
    {
      "rel": "User",
      "href": "http://path/to/glpi/api.php/v1/User/2"
    }
  ]
}
```
