<?php

use Glpi\Application\View\TemplateRenderer;

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access directly to this file");
}

/**
 * Get the data displayed in the tooltip of an item, see item_tooltip.html.twig
 *
 * @return array{comment: string, fields: list<array{label: string, value: string}>}|null null if there is no tooltip to show
 */
function getToolTipforItem($item): ?array
{
    $config = new PluginReservationConfig();

    if (!$config->getConfigurationValue("tooltip")) {
        return null;
    }

    if (!($item instanceof CommonDBTM) || (int) ($item->fields['id'] ?? 0) <= 0 || !$item->can($item->getID(), READ)) {
        return null;
    }

    $comment = '';
    if ($config->getConfigurationValue("comment")) {
        $comment = (string) ($item->fields["comment"] ?? '');
    }

    $fields = [];
    if ($config->getConfigurationValue("location") && array_key_exists("locations_id", $item->fields)) {
        $fields[] = ['label' => __('Location'), 'value' => getLocationFromItem($item)];
    }
    if ($config->getConfigurationValue("group") && !empty($item->fields['groups_id'])) {
        $fields[] = ['label' => __('Group'), 'value' => getGroupFromItem($item)];
    }
    if ($config->getConfigurationValue("inventory") && array_key_exists("otherserial", $item->fields)) {
        $fields[] = ['label' => __('Inventory number'), 'value' => $item->fields["otherserial"]];
    }
    if ($config->getConfigurationValue("serial") && array_key_exists("serial", $item->fields)) {
        $fields[] = ['label' => __('Serial number'), 'value' => $item->fields["serial"]];
    }
    if ($config->getConfigurationValue("man_model")) {
        $fields[] = [
            'label' => __('Manufacturer') . " & " . __('Model'),
            'value' => getManufacturerFromItem($item) . " | " . getModelFromItem($item),
        ];
    }
    if ($config->getConfigurationValue("status") && $item->isField("states_id")) {
        $fields[] = ['label' => __('Status'), 'value' => getStatusFromItem($item)];
    }

    return ['comment' => $comment, 'fields' => $fields];
}

function getGroupFromItem($item)
{
    $group_ids = (array) $item->fields['groups_id'];
    $group_names = [];
    foreach ($group_ids as $group_id) {
        $group_name = Dropdown::getDropdownName('glpi_groups', $group_id);
        if ($group_name !== '') {
            $group_names[] = $group_name;
        }
    }
    return implode(', ', $group_names);
}

function getLocationFromItem($item)
{
    $location_id = $item->fields["locations_id"];
    $location_tmp = new Location();
    $location_tmp->getFromDB($location_id);
    return $location_tmp->getName();
}

function getStatusFromItem($item)
{
    $states_id = $item->fields["states_id"];
    $states_tmp = new State();
    $states_tmp->getFromDB($states_id);
    return $states_tmp->getName();
}

function getManufacturerFromItem($item)
{
    $manufacturer_id = $item->fields["manufacturers_id"];
    $manufacturer_tmp = new Manufacturer();
    $manufacturer_tmp->getFromDB($manufacturer_id);
    return $manufacturer_tmp->getName();
}

function getModelFromItem($item)
{
    global $DB;
    $typemodel = "N/A";
    $modeltable = getSingular($item->getTable()) . "models";
    if ($modeltable) {
        $modelfield = getForeignKeyFieldForTable($modeltable);
        if ($modelfield) {
            if (!$item->isField($modelfield)) {
                // field not found, trying other method
                $modeltable = substr($item->getTable(), 0, -1) . "models";
                $modelfield = getForeignKeyFieldForTable($modeltable);
            }
            if ($DB->tableExists($modeltable)) {
                $query = "SELECT `$modeltable`.`name` AS model
                    FROM `$modeltable` 
                    WHERE `$modeltable`.`id` = " . $item->fields[$modelfield];
                if ($resmodel = $DB->doQuery($query)) {
                    while ($rowModel = $DB->fetchAssoc($resmodel)) {
                        $typemodel = $rowModel["model"];
                    }
                }
            }
        }
    }
    return $typemodel;
}

class PluginReservationMenu extends CommonGLPI
{
    public static function getTypeName($nb = 0)
    {
        return PluginReservationReservation::getTypeName($nb);
    }

    public static function getMenuName()
    {
        return PluginReservationMenu::getTypeName(2);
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

    public static function canView(): bool
    {
        return Reservation::canView();
    }

    public static function getForbiddenActionsForMenu()
    {
        return ['add', 'template'];
    }

    public function defineTabs($options = [])
    {
        $ong = [];
        $this->addStandardTab(__CLASS__, $ong, $options);
        return $ong;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        $ong = [];
        $config = new PluginReservationConfig();
        $i = 1;
        if ($config->getConfigurationValue("tabmine", 0)) {
            $ong[$i] = __('My Reservations', "reservation");
            $i++;
        }
        if ($config->getConfigurationValue("tabcurrent", 1)) {
            $ong[$i] = __('Current Reservations', "reservation");
            $i++;
        }
        if ($config->getConfigurationValue("tabcoming")) {
            $ong[$i] = __('Current and Incoming Reservations', "reservation");
            $i++;
        }
        $ong[$i] = __('Available Hardware', "reservation");
        return $ong;
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        $config = new PluginReservationConfig();
        $tabmine = $config->getConfigurationValue("tabmine", 0);
        $tabcurrent = $config->getConfigurationValue("tabcurrent", 1);
        $tabcoming = $config->getConfigurationValue("tabcoming", 0);

        $tabs = [];
        if ($tabmine) {
            array_push($tabs, 'PluginReservationMenu::displayTabContentForMyReservations');
        }

        if ($tabcurrent) {
            array_push($tabs, 'PluginReservationMenu::displayTabContentForCurrentReservations');
        }

        if ($tabcoming) {
            array_push($tabs, 'PluginReservationMenu::displayTabContentForAllReservations');
        }

        array_push($tabs, 'PluginReservationMenu::displayTabContentForAvailableHardware');

        if (array_key_exists($tabnum - 1, $tabs)) {
            $tabs[$tabnum - 1]($item);
        }
        return true;
    }

    public static function getDateFormat()
    {
        $format = $_SESSION["glpidate_format"];

        switch ($format) {
            case '0':
                return 'Y-m-d';
                break;
            case '1':
                return 'd-m-Y';
                break;
            case '2':
                return 'm-d-y';
                break;
        }
    }

    /**
     *
     */
    public static function arrayGroupBy($array, $element)
    {
        $result = [];
        foreach ($array as $one) {
            $result[$one[$element]][] = $one;
        }
        return $result;
    }

    public static function displayTabContentForMyReservations()
    {
        $form_dates = $_SESSION['glpi_plugin_reservation_form_dates'];
        $begin = $form_dates["begin"];
        $end = $form_dates["end"];
        $user_id = $_SESSION['glpiID'];

        $filters = [
            'AND' => [
                'end' => ['>', $begin],
                'begin' => ['<', $end],
                'users_id' => $user_id,
            ],
        ];
        $list = PluginReservationReservation::getAllReservations($filters);
        $ReservationsOfUser = self::arrayGroupBy($list, 'users_id');
        ksort($ReservationsOfUser);

        self::displayTabReservations($begin, $end, $ReservationsOfUser, true);
    }

    /**
     *
     */
    public static function displayTabContentForCurrentReservations()
    {
        global $CFG_GLPI, $DB;

        if (!Session::haveRightsOr(ReservationItem::$rightname, [READ, ReservationItem::RESERVEANITEM])) {
            return false;
        }

        $form_dates = $_SESSION['glpi_plugin_reservation_form_dates'];
        $begin = $form_dates["begin"];
        $end = $form_dates["end"];

        $filters = [
            'AND' => [
                'end' => ['>', $begin],
                'begin' => ['<', $end],
            ],
        ];
        $list = PluginReservationReservation::getAllReservations($filters);
        $ReservationsByUser = self::arrayGroupBy($list, 'users_id');
        ksort($ReservationsByUser);
        //Toolbox::logInFile('reservations_plugin', "reservations_list : ".json_encode($list)."\n", $force = false);

        self::displayTabReservations($begin, $end, $ReservationsByUser, false);
    }

    /**
     *
     */
    public static function displayTabContentForAllReservations()
    {
        $form_dates = $_SESSION['glpi_plugin_reservation_form_dates'];
        $begin = $form_dates["begin"];
        $end = $form_dates["end"];

        $filters = [
            'AND' => [
                'end' => ['>', $begin],
            ],
        ];
        $list = PluginReservationReservation::getAllReservations($filters);
        $ReservationsByUser = self::arrayGroupBy($list, 'users_id');
        ksort($ReservationsByUser);

        self::displayTabReservations($begin, $end, $ReservationsByUser, true);
    }

    private static function filterEntitiesItems($ReservationsByUser)
    {
        global $DB;
        $filteredArray = [];

        foreach ($ReservationsByUser as $reservation_user => $reservations_user_list) {
            $itemsForUser = [];

            foreach ($reservations_user_list as $reservation_user_info) {
                $reservation = new Reservation();
                $reservation->getFromDB($reservation_user_info['reservations_id']);
                $reservationitems = $reservation->getConnexityItem('reservationitem', 'reservationitems_id');
                $item = $reservationitems->getConnexityItem($reservationitems->fields['itemtype'], 'items_id');

                if (Session::haveAccessToEntity($item->fields["entities_id"])) {
                    array_push($itemsForUser, $reservation_user_info);
                }
            }

            if (count($itemsForUser)) {
                $filteredArray[$reservation_user] = $itemsForUser;
            }
        }
        return $filteredArray;
    }

    /**
     * Format a date and time with the format chosen by the user
     */
    private static function formatDateTime(string $date, string $time_format = 'H:i'): string
    {
        return date(self::getDateFormat() . ' ' . $time_format, strtotime($date));
    }

    /**
     *
     */
    private static function displayTabReservations($begin, $end, $listResaByUser, $includeFuture)
    {
        $config = new PluginReservationConfig();
        $only_ckeckin_own = $config->getConfigurationValue("only_ckeckin_own", 1);

        $users = [];
        foreach (self::filterEntitiesItems($listResaByUser) as $reservation_user => $reservations_user_list) {
            usort($reservations_user_list, function ($a, $b) {
                return strnatcmp($a['begin'], $b['begin']);
            });
            $user = new User();
            $user->getFromDB($reservation_user);
            $reservation_user_id = $user->fields["id"];

            $can_edit = !$only_ckeckin_own
                || $_SESSION['glpiID'] == $reservation_user_id
                || Session::haveRight("reservation", DELETE);

            $rows = [];
            foreach (self::getPeriodSizes($reservations_user_list) as $index => $period_size) {
                $rows[] = self::getReservationRow(
                    $reservations_user_list[$index],
                    array_slice($reservations_user_list, $index, $period_size),
                    $can_edit,
                    $begin,
                    $end,
                );
            }

            $users[] = [
                'name' => formatUserName($reservation_user_id, $user->fields["name"], $user->fields["realname"], $user->fields["firstname"]),
                'reservations' => $rows,
            ];
        }

        TemplateRenderer::getInstance()->display('@reservation/reservations_list.html.twig', [
            'include_future' => $includeFuture,
            'mode_auto' => (bool) $config->getConfigurationValue("mode_auto"),
            'checkin_enabled' => (bool) $config->getConfigurationValue("checkin", 0),
            'form_url' => Toolbox::getItemTypeSearchURL(__CLASS__),
            'users' => $users,
        ]);
    }

    /**
     * Group consecutive reservations made on the same period
     *
     * @param array $reservations reservations sorted by begin date
     * @return array<int, int> for each reservation, size of the period it starts, or 0 if it belongs to the previous one
     */
    private static function getPeriodSizes(array $reservations): array
    {
        $sizes = [];
        $first = 0;
        foreach ($reservations as $index => $reservation) {
            if (
                $index > 0
                && $reservation['begin'] == $reservations[$first]['begin']
                && $reservation['end'] == $reservations[$first]['end']
            ) {
                $sizes[$first]++;
                $sizes[$index] = 0;
            } else {
                $first = $index;
                $sizes[$index] = 1;
            }
        }
        return $sizes;
    }

    /**
     * Get the data needed to display a reservation, see reservations_list.html.twig
     *
     * @param array $reservation_info reservation merged with plugin data
     * @param array $period reservations of the period started by this one, empty if it does not start a period
     */
    private static function getReservationRow(array $reservation_info, array $period, bool $can_edit, string $begin, string $end): array
    {
        $id = $reservation_info['reservations_id'];
        $reservation = new Reservation();
        $reservation->getFromDB($id);
        $reservationitems = $reservation->getConnexityItem('reservationitem', 'reservationitems_id');
        $item = $reservationitems->getConnexityItem($reservationitems->fields['itemtype'], 'items_id');

        $baselinedate = $reservation_info['baselinedate'];
        $is_returned = $reservation_info['effectivedate'] != null;

        $state = '';
        if ($reservation_info["begin"] > $end) {
            $state = 'future';
        }
        if ($baselinedate < $end && $baselinedate < date("Y-m-d H:i:s", time()) && !$is_returned) {
            $state = 'late';
        }

        $available_items = [];
        if ($can_edit) {
            foreach (PluginReservationReservation::getAvailablesItems($reservation->fields['begin'], $reservation->fields['end']) as $available_item) {
                $available_items[] = [
                    'id' => $available_item['id'],
                    'label' => getItemForItemtype($available_item['itemtype'])->getTypeName() . ' - ' . $available_item["name"],
                ];
            }
        }

        $ids = array_column($period, 'reservations_id', 'reservations_id');

        return [
            'id' => $id,
            'item_name' => $item->fields['name'],
            'item_url' => $item->getFormURLWithID($item->fields['id']),
            'tooltip' => getToolTipforItem($item),
            'state' => $state,
            'first_of_period' => $period !== [],
            'period_size' => count($period),
            'begin' => self::formatDateTime($reservation->fields['begin']),
            'end' => self::formatDateTime($baselinedate),
            'comment' => $reservation->fields['comment'],
            'is_leaving' => date("Y-m-d", strtotime($reservation->fields['begin'])) == date("Y-m-d", strtotime($begin)),
            'is_returning' => date("Y-m-d", strtotime($baselinedate)) == date("Y-m-d", strtotime($end)),
            'checkin_date' => $reservation_info['checkindate'] != null ? self::formatDateTime($reservation_info['checkindate']) : null,
            'checkout_date' => $is_returned ? self::formatDateTime($reservation_info['effectivedate'], '\à H:i:s') : null,
            'can_edit' => $can_edit,
            'available_items' => $available_items,
            'edit_url' => Toolbox::getItemTypeFormURL('Reservation') . '?id=' . $id,
            'multiedit_url' => 'multiedit.form.php?' . http_build_query(['ids' => $ids]),
            'can_mail' => $baselinedate < date("Y-m-d H:i", time()) && !$is_returned,
            'mailing_date' => isset($reservation_info['mailingdate']) ? self::formatDateTime($reservation_info['mailingdate']) : null,
        ];
    }

    /**
     * largement inspiré de la methode ReservationItem::showListSimple
     */
    public static function getReservationTypes()
    {
        global $CFG_GLPI, $DB;

        $reservation_types     = [];

        $iterator = $DB->request([
            'SELECT'          => 'itemtype',
            'DISTINCT'        => true,
            'FROM'            => 'glpi_reservationitems',
            'WHERE'           => [
                'is_active' => 1,
            ] + getEntitiesRestrictCriteria('glpi_reservationitems', 'entities_id', $_SESSION['glpiactiveentities'], true),
        ]);

        foreach ($iterator as $data) {
            /** @var array{itemtype: string} $data */
            if (is_a($data['itemtype'], CommonDBTM::class, true)) {
                $reservation_types[$data['itemtype']] = $data['itemtype']::getTypeName();
            }
        }

        $iterator = $DB->request([
            'SELECT'    => [
                'glpi_peripheraltypes.name',
                'glpi_peripheraltypes.id',
            ],
            'FROM'      => 'glpi_peripheraltypes',
            'LEFT JOIN' => [
                'glpi_peripherals'      => [
                    'ON' => [
                        'glpi_peripheraltypes'  => 'id',
                        'glpi_peripherals'      => 'peripheraltypes_id',
                    ],
                ],
                'glpi_reservationitems' => [
                    'ON' => [
                        'glpi_reservationitems' => 'items_id',
                        'glpi_peripherals'      => 'id',
                    ],
                ],
            ],
            'WHERE'     => [
                'itemtype'           => 'Peripheral',
                'is_active'          => 1,
                'peripheraltypes_id' => ['>', 0],
            ] + getEntitiesRestrictCriteria('glpi_reservationitems', 'entities_id', $_SESSION['glpiactiveentities'], true),
            'ORDERBY'   => 'glpi_peripheraltypes.name',
        ]);

        foreach ($iterator as $ptype) {
            $id = $ptype['id'];
            $reservation_types["Peripheral#$id"] = $ptype['name'];
        }

        return $reservation_types;
    }

    /**
     *
     */
    public static function displayTabContentForAvailableHardware()
    {
        if (!Session::haveRightsOr(ReservationItem::$rightname, [READ, ReservationItem::RESERVEANITEM])) {
            return false;
        }

        if (isset($_SESSION['glpi_saved']['PluginReservationMenu'])) {
            $_POST = $_SESSION['glpi_saved']['PluginReservationMenu'];
        }
        $begin = $_SESSION['glpi_plugin_reservation_form_dates']["begin"];
        $end   = $_SESSION['glpi_plugin_reservation_form_dates']["end"];

        $plugin_config = new PluginReservationConfig();
        $custom_categories = $plugin_config->getConfigurationValue("custom_categories", 0);
        $filter_selections = PluginReservationFilter::visibleSelections(
            PluginReservationFilter::resolveSelections(
                PluginReservationFilter::getEnabled(),
                $_SESSION['glpi_plugin_reservation_filters'] ?? [],
                [],
            ),
        );

        if ($custom_categories) {
            $available_reservationsitem = PluginReservationCategory::getReservationItems($begin, $end, true, ['availability_filters' => $filter_selections]);
            $categories = self::getItemsInCustomCategories($available_reservationsitem);
        } else {
            $available_reservationsitem = PluginReservationReservation::getAvailablesItems($begin, $end, $filter_selections);
            $categories = self::getItemsInTypesCategories($available_reservationsitem);
        }

        TemplateRenderer::getInstance()->display('@reservation/available_items.html.twig', [
            'form_url' => Reservation::getFormURL(),
            'begin' => $begin,
            'end' => $end,
            'show_entity' => Session::isMultiEntitiesMode(),
            'categories' => $categories,
        ]);
    }

    /**
     * @return list<array{name: string, items: array}> non-empty categories, see available_items.html.twig
     */
    private static function getItemsInCustomCategories($available_reservationsitem = []): array
    {
        $plugin_config = new PluginReservationConfig();
        $use_items_types = $plugin_config->getConfigurationValue("use_items_types", 0);

        $categories = [];

        // the custom categories first
        foreach (PluginReservationCategory::getCategoriesNames() as $category_name) {
            if ($category_name != 'zzpluginnotcategorized') {
                $category_items = array_filter(
                    $available_reservationsitem,
                    function ($element) use ($category_name) {
                        return ($element['category_name'] == $category_name);
                    },
                );
                if ($category_items !== []) {
                    $categories[] = self::getCategory($category_name, PluginReservationCategory::sortItemsByPriority($category_items));
                }
            }
        }

        // the remaining items
        $remaining_items = array_filter(
            $available_reservationsitem,
            function ($element) {
                return $element['category_name'] == 'zzpluginnotcategorized' || is_null($element['category_name']);
            },
        );

        if ($use_items_types) {
            return array_merge($categories, self::getItemsInTypesCategories($remaining_items));
        }
        if ($remaining_items !== []) {
            $categories[] = self::getCategory('', $remaining_items);
        }
        return $categories;
    }

    /**
     * @return list<array{name: string, items: array}> non-empty categories, see available_items.html.twig
     */
    private static function getItemsInTypesCategories($available_reservationsitem = []): array
    {
        global $CFG_GLPI;

        $categories = [];
        foreach ($CFG_GLPI["reservation_types"] as $itemtype) {
            $type_items = array_filter(
                $available_reservationsitem,
                function ($element) use ($itemtype) {
                    return ($element['itemtype'] == $itemtype);
                },
            );
            if ($type_items !== []) {
                $categories[] = self::getCategory(getItemForItemtype($itemtype)->getTypeName(), $type_items);
            }
        }
        return $categories;
    }

    /**
     * Get the data needed to display a category of available items
     */
    private static function getCategory(string $category_name, array $category_items): array
    {
        $showentity = Session::isMultiEntitiesMode();

        $items = [];
        foreach ($category_items as $reservation_item) {
            $item = getItemForItemtype($reservation_item['itemtype']);
            $item->getFromDB($reservation_item['items_id']);
            $items[] = [
                'id' => $reservation_item['id'],
                'name' => $item->fields['name'],
                'url' => $item->getFormURLWithID($item->fields['id']),
                'comment' => $reservation_item['comment'] ?? '',
                'entity' => $showentity ? Dropdown::getDropdownName("glpi_entities", $reservation_item["entities_id"]) : '',
                'tooltip' => getToolTipforItem($item),
            ];
        }

        return ['name' => $category_name, 'items' => $items];
    }
}
