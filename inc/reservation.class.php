<?php

use Glpi\DBAL\QueryExpression;
use Glpi\Event;

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access directly to this file");
}

// function getGLPIUrl()
// {
//    return str_replace("plugins/reservation/front/reservation.php", "", $_SERVER['SCRIPT_NAME']);
// }

class PluginReservationReservation extends CommonDBTM
{
    // From CommonDBChild
    public static $reservations_id = 'reservations_id';

    /**
     * @param $nb  integer  for singular or plural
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
     * @param string[] $filters [optional] filters to apply to DB request
     * @return array GLPI reservations mixed with plugin reservations
     */
    public static function getAllReservations($filters = [], $options = [])
    {
        global $DB;

        $res = [];
        $reservation_table = getTableForItemType(Reservation::class);
        $plugin_table = getTableForItemType(__CLASS__);

        $criteria = [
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
        ];
        foreach ($filters as $filter) {
            $criteria['WHERE'][] = [$filter];
        }

        foreach ($options as $option) {
            $criteria['WHERE'][] = [$option];
        }
        $iterator = $DB->request($criteria);
        foreach ($iterator as $row) {
            $res[] = $row;
        }

        return $res;
    }

    /**
     * get all available  reservation items for this date
     * @param string $begin the begin date with format "Y-m-d H:i:s"
     * @param string $end the end date with "Y-m-d H:i:s"
     * @return array array of reservations items
     */
    public static function getAvailablesItems($begin, $end, array $filters = [])
    {
        global $DB, $CFG_GLPI;

        if (isset($_SESSION['glpi_saved']['PluginReservationMenu'])) {
            $_POST = $_SESSION['glpi_saved']['PluginReservationMenu'];
        }

        $result = [];

        foreach ($CFG_GLPI["reservation_types"] as $itemtype) {
            if (!($item = getItemForItemtype($itemtype))) {
                continue;
            }
            $itemtable = getTableForItemType($itemtype);
            $itemname  = $item::getNameField();
            $otherserial = new QueryExpression($DB->quote('') . ' AS ' . $DB::quoteName('otherserial'));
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
                ] + getEntitiesRestrictCriteria($itemtable, '', $_SESSION['glpiactiveentities'], $item->maybeRecursive()),
                'ORDERBY'      => [
                    "$itemtable.entities_id",
                    "$itemtable.$itemname",
                ],
            ];
            if ($has_location) {
                $criteria['LEFT JOIN']['glpi_locations'] = [
                    'ON' => [
                        $itemtable => 'locations_id',
                        'glpi_locations' => 'id',
                    ],
                ];
            }
            $criteria['LEFT JOIN']['glpi_reservations'] = [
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
            $criteria['WHERE'][] = ['glpi_reservations.id' => null];

            if (!empty($_POST["reservation_types"])) {
                $tmp = explode('#', $_POST["reservation_types"]);
                $criteria['WHERE'][] = ['glpi_reservationitems.itemtype' => $tmp[0]];
                if (
                    isset($tmp[1]) && ($tmp[0] === Peripheral::class)
                    && ($itemtype === Peripheral::class)
                ) {
                    $criteria['LEFT JOIN']['glpi_peripheraltypes'] = [
                        'ON' => [
                            'glpi_peripherals'      => 'peripheraltypes_id',
                            'glpi_peripheraltypes'  => 'id',
                        ],
                    ];
                    $criteria['WHERE'][] = ["$itemtable.peripheraltypes_id" => $tmp[1]];
                }
            }

            if (!PluginReservationFilter::applyCriteria($criteria, $item, $itemtable, $filters)) {
                continue;
            }

            $iterator = $DB->request($criteria);
            foreach ($iterator as $row) {
                $result[] = array_merge($row, ['itemtype' => $itemtype]);
            }
        }
        return $result;
    }

    /**
     * Send an email for this reservation
     */
    public static function sendMail($reservation_id)
    {
        global $DB, $CFG_GLPI;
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
                'reservations_id' => intval($reservation_id),
            ],
        );

        Event::log(
            $reservation_id,
            "reservation",
            4,
            "inventory",
            sprintf(
                __('%1$s sends email for the reservation %2$s'),
                $_SESSION["glpiname"],
                $reservation_id,
            ),
        );
        Toolbox::logInFile('reservations_plugin', "sendMail : " . $reservation_id . "\n", $force = false);
        return true;
    }

    /**
     * checkout a reservation
     * @param int $reservation_id the id of reservation
     */
    public static function checkoutReservation($reservation_id)
    {
        global $DB, $CFG_GLPI;

        $tablename = getTableForItemType(__CLASS__);
        $DB->update(
            $tablename,
            [
                'effectivedate' => date("Y-m-d H:i:s", time()),
            ],
            [
                'reservations_id' => intval($reservation_id),
            ],
        );

        $DB->update(
            'glpi_reservations',
            [
                'end' => date("Y-m-d H:i:s", time()),
            ],
            [
                'id' => intval($reservation_id),
            ],
        );

        Event::log(
            $reservation_id,
            "reservation",
            4,
            "inventory",
            sprintf(
                __('%1$s marks the reservation %2$s as returned'),
                $_SESSION["glpiname"],
                $reservation_id,
            ),
        );
        Toolbox::logInFile('reservations_plugin', "checkoutReservation : " . $reservation_id . "\n", $force = false);
        return true;
    }

    /**
     * checkin a reservation
     * @since 2.2.0
     * @param int $reservation_id the id of reservation
     */
    public static function checkinReservation($reservation_id)
    {
        global $DB;

        $resa = new Reservation();
        $resa->getFromDb($reservation_id);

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
                    'reservations_id' => intval($reservation_id),
                ],
            );

            Event::log(
                $reservation_id,
                "reservation",
                4,
                "inventory",
                sprintf(
                    __('%1$s marks the reservation %2$s as gone'),
                    $_SESSION["glpiname"],
                    $reservation_id,
                ),
            );
            Toolbox::logInFile('reservations_plugin', "checkinReservation : " . $reservation_id . "\n", $force = false);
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
    public static function addItemToResa($item_id, $reservation_id)
    {
        $resa = new Reservation();
        $resa->getFromDb($reservation_id);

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
                    $_SESSION["glpiname"],
                    $newID,
                    $item_id,
                ),
            );
            Toolbox::logInFile('reservations_plugin', "addItemToResa : " . $item_id . " => " . $reservation_id . "\n", $force = false);
            return true;
        } else {
            Toolbox::logInFile('reservations_plugin', "Error in addItemToResa : " . $item_id . " <=> " . $reservation_id . "\n", $force = false);
        }
        return false;
    }

    /**
     * Replace an item to an existing reservation
     * @param int $item_id id of the item to replace
     * @param int $reservation_id id of the concerned reservation
     */
    public static function switchItemToResa($item_id, $reservation_id)
    {
        $resa = new Reservation();
        $resa->getFromDb($reservation_id);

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
                    $_SESSION["glpiname"],
                    $reservation_id,
                    $item_id,
                ),
            );
            Toolbox::logInFile('reservations_plugin', "switchItemToResa : " . $item_id . " <=> " . $reservation_id . "\n", $force = false);
            return true;
        } else {
            Toolbox::logInFile('reservations_plugin', "Error in switchItemToResa : " . $item_id . " <=> " . $reservation_id . "\n", $force = false);
        }
        return false;
    }
}
