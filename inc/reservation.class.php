<?php

use Glpi\DBAL\QueryExpression;
use Glpi\Event;

// function getGLPIUrl()
// {
//    return str_replace("plugins/reservation/front/reservation.php", "", $_SERVER['SCRIPT_NAME']);
// }

/**
 * @phpstan-type ReservationRow array{
 *     reservations_id: int,
 *     reservationitems_id: int,
 *     users_id: int,
 *     begin: string,
 *     end: string,
 *     comment: string,
 *     baselinedate: string,
 *     effectivedate: string|null,
 *     mailingdate: string|null,
 *     checkindate: string|null
 * }
 * @phpstan-type ItemRow array{
 *     id: int,
 *     items_id: int,
 *     itemtype: class-string<CommonDBTM>,
 *     name: string,
 *     comment: string,
 *     entities_id: int,
 *     otherserial: string,
 *     location: int|null
 * }
 */
class PluginReservationReservation extends CommonDBTM
{
    // From CommonDBChild
    public static string $reservations_id = 'reservations_id';

    /**
     * @param int $nb for singular or plural
     **/
    public static function getTypeName($nb = 0)
    {
        return _n('Reservation', 'Reservations', $nb, 'reservation');
    }

    public static function getMenuName()
    {
        return PluginReservationReservation::getTypeName(2);
    }

    public static function canCreate(): bool
    {
        return Reservation::canCreate();
    }

    public static function canDelete(): bool
    {
        return Reservation::canDelete();
    }

    public static function canUpdate(): bool
    {
        return Reservation::canUpdate();
    }

    /**
     * get all reservations info merged with plugin_reservation info
     * @param array<mixed> $filters [optional] filters to apply to DB request
     * @param array<mixed> $options [optional] other filters
     * @return list<ReservationRow> GLPI reservations mixed with plugin reservations
     */
    public static function getAllReservations(array $filters = [], array $options = []): array
    {
        global $DB;

        $res = [];
        $reservation_table = getTableForItemType(Reservation::class);
        $plugin_table = getTableForItemType(__CLASS__);

        $where = [];
        foreach (array_merge(array_values($filters), array_values($options)) as $filter) {
            $where[] = [$filter];
        }

        $iterator = $DB->request([
            'FROM'   => [
                $reservation_table,
            ],
            'INNER JOIN' => [
                $plugin_table => [
                    'ON' => [
                        $plugin_table => "reservations_id",
                        $reservation_table => "id",
                    ],
                ],
            ],
            'WHERE' => $where,
        ]);
        foreach ($iterator as $row) {
            $row = PluginReservationValue::toArray($row);
            $res[] = [
                'reservations_id' => PluginReservationValue::toInt($row['reservations_id'] ?? 0),
                'reservationitems_id' => PluginReservationValue::toInt($row['reservationitems_id'] ?? 0),
                'users_id' => PluginReservationValue::toInt($row['users_id'] ?? 0),
                'begin' => PluginReservationValue::toString($row['begin'] ?? ''),
                'end' => PluginReservationValue::toString($row['end'] ?? ''),
                'comment' => PluginReservationValue::toString($row['comment'] ?? ''),
                'baselinedate' => PluginReservationValue::toString($row['baselinedate'] ?? ''),
                'effectivedate' => PluginReservationValue::toNullableString($row['effectivedate'] ?? null),
                'mailingdate' => PluginReservationValue::toNullableString($row['mailingdate'] ?? null),
                'checkindate' => PluginReservationValue::toNullableString($row['checkindate'] ?? null),
            ];
        }

        return $res;
    }

    /**
     * Get the hardware concerned by a reservation
     *
     * @return CommonDBTM|null null if it has been deleted
     */
    public static function getReservedItem(Reservation $reservation): ?CommonDBTM
    {
        $reservationitem = new ReservationItem();
        if (!$reservationitem->getFromDB(PluginReservationValue::toInt($reservation->fields['reservationitems_id'] ?? 0))) {
            return null;
        }
        $item = getItemForItemtype(PluginReservationValue::toString($reservationitem->fields['itemtype']));
        if (!($item instanceof CommonDBTM) || !$item->getFromDB(PluginReservationValue::toInt($reservationitem->fields['items_id']))) {
            return null;
        }
        return $item;
    }

    /**
     * Check that the user can check in, check out, or add and replace the items of the reservations of a user
     */
    public static function canManageReservationsOf(int $users_id): bool
    {
        return !PluginReservationConfig::getConfigurationValue('only_ckeckin_own', 1)
            || Session::getLoginUserID() === $users_id
            || Session::haveRight(Reservation::$rightname, DELETE);
    }

    /**
     * Same check as above for a single reservation, whose item must also be accessible
     */
    public static function canManage(int $reservation_id): bool
    {
        $reservation = new Reservation();
        if (!$reservation->getFromDB($reservation_id)) {
            return false;
        }
        $item = self::getReservedItem($reservation);
        return $item !== null
            && Session::haveAccessToEntity($item->getEntityID(), $item->isRecursive())
            && self::canManageReservationsOf(PluginReservationValue::toInt($reservation->fields['users_id']));
    }

    /**
     * @return list<class-string<CommonDBTM>> types of the hardware that can be reserved
     */
    public static function getReservableTypes(): array
    {
        global $CFG_GLPI;

        $types = [];
        foreach (PluginReservationValue::toArray($CFG_GLPI["reservation_types"]) as $itemtype) {
            if (is_string($itemtype) && is_a($itemtype, CommonDBTM::class, true)) {
                $types[] = $itemtype;
            }
        }
        return $types;
    }

    /**
     * Get the data shared by getAvailablesItems() and PluginReservationCategory::getReservationItems()
     *
     * @param array<mixed> $row
     * @param class-string<CommonDBTM> $itemtype
     *
     * @return ItemRow
     */
    public static function getItemRow(array $row, string $itemtype): array
    {
        return [
            'id' => PluginReservationValue::toInt($row['id'] ?? 0),
            'items_id' => PluginReservationValue::toInt($row['items_id'] ?? 0),
            'itemtype' => $itemtype,
            'name' => PluginReservationValue::toString($row['name'] ?? ''),
            'comment' => PluginReservationValue::toString($row['comment'] ?? ''),
            'entities_id' => PluginReservationValue::toInt($row['entities_id'] ?? 0),
            'otherserial' => PluginReservationValue::toString($row['otherserial'] ?? ''),
            'location' => PluginReservationValue::toNullableInt($row['location'] ?? null),
        ];
    }

    /**
     * get all available  reservation items for this date
     * @param string $begin the begin date with format "Y-m-d H:i:s"
     * @param string $end the end date with "Y-m-d H:i:s"
     * @param array<string, list<int>> $filters ids selected in the filters, see PluginReservationFilter
     * @return list<ItemRow> array of reservations items
     */
    public static function getAvailablesItems(string $begin, string $end, array $filters = []): array
    {
        global $DB;

        PluginReservationMenu::restoreSavedForm();

        $result = [];

        foreach (self::getReservableTypes() as $itemtype) {
            $item = getItemForItemtype($itemtype);
            $itemtable = getTableForItemType($itemtype);
            $itemname  = $item::getNameField();
            $otherserial = new QueryExpression("''", 'otherserial');
            if ($item->isField('otherserial')) {
                $otherserial = "$itemtable.otherserial AS otherserial";
            }
            $has_location = $item->isField('locations_id');
            $location = $has_location ? 'glpi_locations.id AS location' : new QueryExpression('NULL AS ' . $DB::quoteName('location'));
            $criteria = [
                'SELECT' => [
                    'glpi_reservationitems.id',
                    'glpi_reservationitems.comment',
                    "$itemtable.$itemname AS name",
                    "$itemtable.entities_id AS entities_id",
                    $otherserial,
                    $location,
                    'glpi_reservationitems.items_id AS items_id',
                ],
                'FROM'   => ReservationItem::getTable(),
                'INNER JOIN'   => [
                    $itemtable  => [
                        'ON'  => [
                            'glpi_reservationitems' => 'items_id',
                            $itemtable              => 'id', [
                                'AND' => [
                                    'glpi_reservationitems.itemtype' => $itemtype,
                                ],
                            ],
                        ],
                    ],
                ],
                'WHERE'        => [
                    'glpi_reservationitems.is_active'   => 1,
                    "$itemtable.is_deleted"             => 0,
                ] + getEntitiesRestrictCriteria($itemtable, '', Session::getActiveEntities(), $item->maybeRecursive()),
                'ORDERBY'      => [
                    "$itemtable.entities_id",
                    "$itemtable.$itemname",
                ],
            ];
            $joins = [];
            if ($has_location) {
                $joins['glpi_locations'] = [
                    'ON' => [
                        $itemtable => 'locations_id',
                        'glpi_locations' => 'id',
                    ],
                ];
            }
            $joins['glpi_reservations'] = [
                'ON'  => [
                    'glpi_reservationitems' => 'id',
                    'glpi_reservations'     => 'reservationitems_id', [
                        'AND' => [
                            'glpi_reservations.end'    => ['>', $begin],
                            'glpi_reservations.begin'  => ['<', $end],
                        ],
                    ],
                ],
            ];
            $where = [['glpi_reservations.id' => null]];

            $selected_type = PluginReservationValue::toString($_POST["reservation_types"] ?? '');
            if (!empty($selected_type)) {
                $tmp = explode('#', $selected_type);
                $where[] = ['glpi_reservationitems.itemtype' => $tmp[0]];
                if (
                    isset($tmp[1]) && ($tmp[0] === Peripheral::class)
                    && ($itemtype === Peripheral::class)
                ) {
                    $joins['glpi_peripheraltypes'] = [
                        'ON' => [
                            'glpi_peripherals'      => 'peripheraltypes_id',
                            'glpi_peripheraltypes'  => 'id',
                        ],
                    ];
                    $where[] = ["$itemtable.peripheraltypes_id" => $tmp[1]];
                }
            }

            $filter_criteria = PluginReservationFilter::getCriteria($item, $itemtable, $filters);
            if ($filter_criteria === null) {
                continue;
            }

            $criteria['LEFT JOIN'] = $joins;
            $criteria['WHERE'] = array_merge($criteria['WHERE'], $where, $filter_criteria);
            foreach ($DB->request($criteria) as $row) {
                $result[] = self::getItemRow(PluginReservationValue::toArray($row), $itemtype);
            }
        }
        return $result;
    }

    /**
     * Send an email for this reservation
     */
    public static function sendMail(int $reservation_id): bool
    {
        global $DB;
        $reservation = new Reservation();
        $reservation->getFromDB($reservation_id);
        NotificationEvent::raiseEvent('plugin_reservation_expiration', $reservation);

        $tablename = getTableForItemType(__CLASS__);
        $DB->update(
            $tablename,
            [
                'mailingdate' => date("Y-m-d H:i:s", time()),
            ],
            [
                'reservations_id' => $reservation_id,
            ],
        );

        Event::log(
            $reservation_id,
            "reservation",
            4,
            "inventory",
            sprintf(
                __('%1$s sends email for the reservation %2$s'),
                PluginReservationValue::toString($_SESSION["glpiname"] ?? ''),
                $reservation_id,
            ),
        );
        Toolbox::logInFile('reservations_plugin', "sendMail : " . $reservation_id . "\n");
        return true;
    }

    /**
     * checkout a reservation
     * @param int $reservation_id the id of reservation
     */
    public static function checkoutReservation(int $reservation_id): bool
    {
        global $DB;

        $tablename = getTableForItemType(__CLASS__);
        $DB->update(
            $tablename,
            [
                'effectivedate' => date("Y-m-d H:i:s", time()),
            ],
            [
                'reservations_id' => $reservation_id,
            ],
        );

        $DB->update(
            'glpi_reservations',
            [
                'end' => date("Y-m-d H:i:s", time()),
            ],
            [
                'id' => $reservation_id,
            ],
        );

        Event::log(
            $reservation_id,
            "reservation",
            4,
            "inventory",
            sprintf(
                __('%1$s marks the reservation %2$s as returned'),
                PluginReservationValue::toString($_SESSION["glpiname"] ?? ''),
                $reservation_id,
            ),
        );
        Toolbox::logInFile('reservations_plugin', "checkoutReservation : " . $reservation_id . "\n");
        return true;
    }

    /**
     * checkin a reservation
     * @since 2.2.0
     * @param int $reservation_id the id of reservation
     */
    public static function checkinReservation(int $reservation_id): bool
    {
        global $DB;

        $resa = new Reservation();
        $resa->getFromDB($reservation_id);

        $time = time();
        $time -= ($time % MINUTE_TIMESTAMP);
        $now = date("Y-m-d H:i:s", $time);

        $input = $resa->fields;
        $input['begin'] = $now;

        if ($resa->update($input)) {
            $tablename = getTableForItemType(__CLASS__);
            $DB->update(
                $tablename,
                [
                    'checkindate' => date("Y-m-d H:i:s", time()),
                ],
                [
                    'reservations_id' => $reservation_id,
                ],
            );

            Event::log(
                $reservation_id,
                "reservation",
                4,
                "inventory",
                sprintf(
                    __('%1$s marks the reservation %2$s as gone'),
                    PluginReservationValue::toString($_SESSION["glpiname"] ?? ''),
                    $reservation_id,
                ),
            );
            Toolbox::logInFile('reservations_plugin', "checkinReservation : " . $reservation_id . "\n");
            NotificationEvent::raiseEvent('plugin_reservation_checkin', $resa);
            return true;
        }
        return false;
    }

    /**
     * Add an item to an existing reservation
     * @param int $item_id id of the item to add
     * @param int $reservation_id id of the concerned reservation
     */
    public static function addItemToResa(int $item_id, int $reservation_id): bool
    {
        $resa = new Reservation();
        $resa->getFromDB($reservation_id);

        $rr = new Reservation();
        $input = [];
        $input['reservationitems_id'] = $item_id;
        $input['comment'] = $resa->fields['comment'];
        $input['group'] = $rr->getUniqueGroupFor($item_id);
        $input['begin'] = $resa->fields['begin'];
        $input['end'] = $resa->fields['end'];
        $input['users_id'] = $resa->fields['users_id'];

        unset($rr->fields["id"]);
        if ($newID = $rr->add($input)) {
            Event::log(
                $newID,
                "reservation",
                4,
                "inventory",
                sprintf(
                    __('%1$s adds the reservation %2$s for item %3$s'),
                    PluginReservationValue::toString($_SESSION["glpiname"] ?? ''),
                    $newID,
                    $item_id,
                ),
            );
            Toolbox::logInFile('reservations_plugin', "addItemToResa : " . $item_id . " => " . $reservation_id . "\n");
            return true;
        } else {
            Toolbox::logInFile('reservations_plugin', "Error in addItemToResa : " . $item_id . " <=> " . $reservation_id . "\n");
        }
        return false;
    }

    /**
     * Replace an item to an existing reservation
     * @param int $item_id id of the item to replace
     * @param int $reservation_id id of the concerned reservation
     */
    public static function switchItemToResa(int $item_id, int $reservation_id): bool
    {
        $resa = new Reservation();
        $resa->getFromDB($reservation_id);

        $input = $resa->fields;
        $input['reservationitems_id'] = $item_id;


        if ($resa->update($input)) {
            Event::log(
                $reservation_id,
                "reservation",
                4,
                "inventory",
                sprintf(
                    __('%1$s switchs the reservation %2$s with item %3$s'),
                    PluginReservationValue::toString($_SESSION["glpiname"] ?? ''),
                    $reservation_id,
                    $item_id,
                ),
            );
            Toolbox::logInFile('reservations_plugin', "switchItemToResa : " . $item_id . " <=> " . $reservation_id . "\n");
            return true;
        } else {
            Toolbox::logInFile('reservations_plugin', "Error in switchItemToResa : " . $item_id . " <=> " . $reservation_id . "\n");
        }
        return false;
    }
}
