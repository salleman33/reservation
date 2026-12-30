<?php

use Glpi\Application\View\TemplateRenderer;

use function Safe\mktime;
use function Safe\strtotime;

/**
 * Get the data displayed in the tooltip of an item, see item_tooltip.html.twig
 *
 * @return array{comment: string, fields: list<array{label: string, value: string}>}|null null if there is no tooltip to show
 */
function getToolTipforItem(?CommonDBTM $item): ?array
{
    $config = new PluginReservationConfig();

    if (!$config->getConfigurationValue("tooltip")) {
        return null;
    }

    if ($item === null || $item->getID() <= 0 || !$item->can($item->getID(), READ)) {
        return null;
    }

    $comment = '';
    if ($config->getConfigurationValue("comment")) {
        $comment = PluginReservationValue::toString($item->fields["comment"] ?? '');
    }

    $fields = [];
    if ($config->getConfigurationValue("location") && array_key_exists("locations_id", $item->fields)) {
        $fields[] = ['label' => __('Location'), 'value' => getLocationFromItem($item)];
    }
    if ($config->getConfigurationValue("group") && !empty($item->fields['groups_id'])) {
        $fields[] = ['label' => __('Group'), 'value' => getGroupFromItem($item)];
    }
    if ($config->getConfigurationValue("inventory") && array_key_exists("otherserial", $item->fields)) {
        $fields[] = ['label' => __('Inventory number'), 'value' => PluginReservationValue::toString($item->fields["otherserial"])];
    }
    if ($config->getConfigurationValue("serial") && array_key_exists("serial", $item->fields)) {
        $fields[] = ['label' => __('Serial number'), 'value' => PluginReservationValue::toString($item->fields["serial"])];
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

function getGroupFromItem(CommonDBTM $item): string
{
    $group_names = [];
    foreach ((array) $item->fields['groups_id'] as $group_id) {
        $group_name = Dropdown::getDropdownName('glpi_groups', PluginReservationValue::toInt($group_id));
        if ($group_name !== '') {
            $group_names[] = $group_name;
        }
    }
    return implode(', ', $group_names);
}

function getLocationFromItem(CommonDBTM $item): string
{
    $location_tmp = new Location();
    $location_tmp->getFromDB(PluginReservationValue::toInt($item->fields["locations_id"]));
    return $location_tmp->getName();
}

function getStatusFromItem(CommonDBTM $item): string
{
    $states_tmp = new State();
    $states_tmp->getFromDB(PluginReservationValue::toInt($item->fields["states_id"]));
    return $states_tmp->getName();
}

function getManufacturerFromItem(CommonDBTM $item): string
{
    $manufacturer_tmp = new Manufacturer();
    $manufacturer_tmp->getFromDB(PluginReservationValue::toInt($item->fields["manufacturers_id"] ?? 0));
    return $manufacturer_tmp->getName();
}

function getModelFromItem(CommonDBTM $item): string
{
    global $DB;

    $modeltable = getSingular($item->getTable()) . "models";
    $modelfield = getForeignKeyFieldForTable($modeltable);
    if (!$item->isField($modelfield)) {
        // field not found, trying other method
        $modeltable = substr($item->getTable(), 0, -1) . "models";
        $modelfield = getForeignKeyFieldForTable($modeltable);
    }
    if (!$DB->tableExists($modeltable)) {
        return "N/A";
    }

    $iterator = $DB->request([
        'SELECT' => 'name',
        'FROM' => $modeltable,
        'WHERE' => ['id' => PluginReservationValue::toInt($item->fields[$modelfield] ?? 0)],
    ]);
    foreach ($iterator as $row) {
        return PluginReservationValue::toString(PluginReservationValue::toArray($row)['name'] ?? '');
    }
    return "N/A";
}

/**
 * @phpstan-import-type ReservationRow from PluginReservationReservation
 * @phpstan-import-type ItemRow from PluginReservationReservation
 * @phpstan-import-type CategoryItemRow from PluginReservationCategory
 *
 * @phpstan-type Category array{name: string, icon: string, items: list<array<string, mixed>>}
 */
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
            $tabs[] = self::displayTabContentForMyReservations(...);
        }

        if ($tabcurrent) {
            $tabs[] = self::displayTabContentForCurrentReservations(...);
        }

        if ($tabcoming) {
            $tabs[] = self::displayTabContentForAllReservations(...);
        }

        $tabs[] = self::displayTabContentForAvailableHardware(...);

        if (array_key_exists($tabnum - 1, $tabs)) {
            $tabs[$tabnum - 1]();
        }
        return true;
    }

    /**
     * Get the date format chosen by the user
     */
    public static function getDateFormat(): string
    {
        return match (PluginReservationValue::toInt($_SESSION["glpidate_format"] ?? 0)) {
            1 => 'd-m-Y',
            2 => 'm-d-y',
            default => 'Y-m-d',
        };
    }

    /**
     * Get the opening hours of a day, as defined in the configuration of GLPI
     *
     * @return array{begin: string, end: string}
     */
    public static function getDayPeriod(int $timestamp): array
    {
        global $CFG_GLPI;

        $period = [];
        foreach (['planning_begin', 'planning_end'] as $name) {
            $time = explode(':', PluginReservationValue::toString($CFG_GLPI[$name] ?? ''));
            $period[] = date('Y-m-d H:i:s', mktime(
                (int) $time[0],
                (int) ($time[1] ?? 0),
                0,
                (int) date('m', $timestamp),
                (int) date('d', $timestamp),
                (int) date('Y', $timestamp),
            ));
        }
        return ['begin' => $period[0], 'end' => $period[1]];
    }

    /**
     * Get the period shown until the user chooses another one: from now to the end of the day
     *
     * @return array{begin: string, end: string}
     */
    public static function getDefaultPeriod(): array
    {
        $now = time();
        $begin = date('Y-m-d H:i:s', $now);
        $end = self::getDayPeriod($now)['end'];
        return [
            'begin' => $begin,
            'end' => $end > $begin ? $end : date('Y-m-d 23:59:00', $now),
        ];
    }

    /**
     * Get the period chosen by the user
     *
     * @return array{begin: string, end: string}
     */
    public static function getSelectedPeriod(): array
    {
        $dates = PluginReservationValue::toArray($_SESSION['glpi_plugin_reservation_form_dates'] ?? []);
        if (!isset($dates['begin'], $dates['end'])) {
            return self::getDefaultPeriod();
        }
        return [
            'begin' => PluginReservationValue::toString($dates['begin']),
            'end' => PluginReservationValue::toString($dates['end']),
        ];
    }

    /**
     * Keep the submitted form in the session, for the tabs which are loaded later
     */
    public static function saveForm(): void
    {
        $saved = PluginReservationValue::toArray($_SESSION['glpi_saved'] ?? []);
        $saved['PluginReservationMenu'] = $_POST;
        $_SESSION['glpi_saved'] = $saved;
    }

    public static function forgetSavedForm(): void
    {
        $saved = PluginReservationValue::toArray($_SESSION['glpi_saved'] ?? []);
        unset($saved['PluginReservationMenu']);
        $_SESSION['glpi_saved'] = $saved;
    }

    public static function restoreSavedForm(): void
    {
        $saved = PluginReservationValue::toArray($_SESSION['glpi_saved'] ?? []);
        if (is_array($saved['PluginReservationMenu'] ?? null)) {
            $_POST = $saved['PluginReservationMenu'];
        }
    }

    /**
     * @param list<ReservationRow> $reservations
     *
     * @return array<int, non-empty-list<ReservationRow>> reservations of each user, sorted by user id
     */
    private static function groupByUser(array $reservations): array
    {
        $result = [];
        foreach ($reservations as $reservation) {
            $result[$reservation['users_id']][] = $reservation;
        }
        ksort($result);
        return $result;
    }

    public static function displayTabContentForMyReservations(): void
    {
        ['begin' => $begin, 'end' => $end] = self::getSelectedPeriod();
        $user_id = $_SESSION['glpiID'];

        $filters = [
            'AND' => [
                'end' => ['>', $begin],
                'begin' => ['<', $end],
                'users_id' => $user_id,
            ],
        ];
        $list = PluginReservationReservation::getAllReservations($filters);

        self::displayTabReservations($begin, $end, self::groupByUser($list), true);
    }

    /**
     *
     */
    public static function displayTabContentForCurrentReservations(): void
    {
        if (!Session::haveRightsOr(ReservationItem::$rightname, [READ, ReservationItem::RESERVEANITEM])) {
            return;
        }

        ['begin' => $begin, 'end' => $end] = self::getSelectedPeriod();

        $filters = [
            'AND' => [
                'end' => ['>', $begin],
                'begin' => ['<', $end],
            ],
        ];
        $list = PluginReservationReservation::getAllReservations($filters);

        self::displayTabReservations($begin, $end, self::groupByUser($list), false);
    }

    /**
     *
     */
    public static function displayTabContentForAllReservations(): void
    {
        ['begin' => $begin, 'end' => $end] = self::getSelectedPeriod();

        $filters = [
            'AND' => [
                'end' => ['>', $begin],
            ],
        ];
        $list = PluginReservationReservation::getAllReservations($filters);

        self::displayTabReservations($begin, $end, self::groupByUser($list), true);
    }

    /**
     * Keep only the reservations of the items that the user can access
     *
     * @param array<int, non-empty-list<ReservationRow>> $ReservationsByUser
     *
     * @return array<int, non-empty-list<ReservationRow>>
     */
    private static function filterEntitiesItems(array $ReservationsByUser): array
    {
        $filteredArray = [];

        foreach ($ReservationsByUser as $reservation_user => $reservations_user_list) {
            foreach ($reservations_user_list as $reservation_user_info) {
                $reservation = new Reservation();
                $reservation->getFromDB($reservation_user_info['reservations_id']);
                $item = PluginReservationReservation::getReservedItem($reservation);

                if ($item !== null && Session::haveAccessToEntity(PluginReservationValue::toInt($item->fields["entities_id"] ?? 0))) {
                    $filteredArray[$reservation_user][] = $reservation_user_info;
                }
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
     * @param array<int, non-empty-list<ReservationRow>> $listResaByUser
     */
    private static function displayTabReservations(string $begin, string $end, array $listResaByUser, bool $includeFuture): void
    {
        $config = new PluginReservationConfig();

        $users = [];
        foreach (self::filterEntitiesItems($listResaByUser) as $reservation_user => $reservations_user_list) {
            usort($reservations_user_list, function ($a, $b) {
                // the reservations of a group have the same period: they must follow each other
                return [$a['begin'], $a['end']] <=> [$b['begin'], $b['end']];
            });
            $can_edit = PluginReservationReservation::canManageReservationsOf($reservation_user);

            $rows = [];
            $shared = [];
            foreach (self::getPeriodSizes($reservations_user_list) as $index => $period_size) {
                $period = array_slice($reservations_user_list, $index, $period_size);
                if ($period !== []) {
                    // the expected return dates differ when late reservations have been extended until the same date
                    $shared = [
                        'same_end' => count(array_unique(array_column($period, 'baselinedate'))) === 1,
                        'same_comment' => count(array_unique(array_column($period, 'comment'))) === 1,
                    ];
                }
                $rows[] = self::getReservationRow($reservations_user_list[$index], $period, $can_edit, $begin, $end) + $shared;
            }

            $users[] = [
                'name' => getUserName($reservation_user, disable_anon: true),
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
     * @param list<ReservationRow> $reservations reservations sorted by begin date
     * @return array<int, int> for each reservation, size of the period it starts, or 0 if it belongs to the previous one
     */
    private static function getPeriodSizes(array $reservations): array
    {
        $sizes = [];
        $first = 0;
        $size = 0;
        foreach ($reservations as $index => $reservation) {
            if (
                $index > 0
                && $reservation['begin'] == $reservations[$first]['begin']
                && $reservation['end'] == $reservations[$first]['end']
            ) {
                $size++;
                $sizes[$index] = 0;
            } else {
                $first = $index;
                $size = 1;
            }
            $sizes[$first] = $size;
        }
        return $sizes;
    }

    /**
     * Get the data needed to display a reservation, see reservations_list.html.twig
     *
     * @param ReservationRow $reservation_info reservation merged with plugin data
     * @param list<ReservationRow> $period reservations of the period started by this one, empty if it does not start a period
     *
     * @return array<string, mixed>
     */
    private static function getReservationRow(array $reservation_info, array $period, bool $can_edit, string $begin, string $end): array
    {
        $id = $reservation_info['reservations_id'];
        $reservation = new Reservation();
        $reservation->getFromDB($id);
        $item = PluginReservationReservation::getReservedItem($reservation);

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
            foreach (PluginReservationReservation::getAvailablesItems($reservation_info['begin'], $reservation_info['end']) as $available_item) {
                $available_items[] = [
                    'id' => $available_item['id'],
                    'label' => $available_item['itemtype']::getTypeName() . ' - ' . $available_item["name"],
                ];
            }
        }

        $ids = array_column($period, 'reservations_id', 'reservations_id');

        return [
            'id' => $id,
            'item_name' => $item === null ? NOT_AVAILABLE : PluginReservationValue::toString($item->fields['name'] ?? ''),
            'item_url' => $item === null ? '' : $item::getFormURLWithID($item->getID()),
            'tooltip' => getToolTipforItem($item),
            'state' => $state,
            'first_of_period' => $period !== [],
            'period_size' => count($period),
            'begin' => self::formatDateTime($reservation_info['begin']),
            'end' => self::formatDateTime($baselinedate),
            'comment' => $reservation_info['comment'],
            'is_leaving' => date("Y-m-d", strtotime($reservation_info['begin'])) == date("Y-m-d", strtotime($begin)),
            'is_returning' => date("Y-m-d", strtotime($baselinedate)) == date("Y-m-d", strtotime($end)),
            'checkin_date' => $reservation_info['checkindate'] != null ? self::formatDateTime($reservation_info['checkindate']) : null,
            'checkout_date' => $is_returned ? self::formatDateTime($reservation_info['effectivedate'], '\à H:i:s') : null,
            'can_edit' => $can_edit,
            'available_items' => $available_items,
            'edit_url' => Toolbox::getItemTypeFormURL('Reservation') . '?id=' . $id,
            'multiedit_url' => 'multiedit.form.php?' . http_build_query(['ids' => $ids]),
            'can_mail' => $baselinedate < date("Y-m-d H:i", time()) && !$is_returned,
            'mailing_date' => $reservation_info['mailingdate'] !== null ? self::formatDateTime($reservation_info['mailingdate']) : null,
        ];
    }

    /**
     * largement inspiré de la methode ReservationItem::showListSimple
     *
     * @return array<string, string> names of the types, and of the peripheral types, that can be reserved
     */
    public static function getReservationTypes(): array
    {
        global $DB;

        $reservation_types     = [];

        $iterator = $DB->request([
            'SELECT'          => 'itemtype',
            'DISTINCT'        => true,
            'FROM'            => 'glpi_reservationitems',
            'WHERE'           => [
                'is_active' => 1,
            ] + getEntitiesRestrictCriteria('glpi_reservationitems', 'entities_id', Session::getActiveEntities(), true),
        ]);

        foreach ($iterator as $data) {
            $itemtype = PluginReservationValue::toString(PluginReservationValue::toArray($data)['itemtype'] ?? '');
            if (is_a($itemtype, CommonDBTM::class, true)) {
                $reservation_types[$itemtype] = $itemtype::getTypeName();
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
            ] + getEntitiesRestrictCriteria('glpi_reservationitems', 'entities_id', Session::getActiveEntities(), true),
            'ORDERBY'   => 'glpi_peripheraltypes.name',
        ]);

        foreach ($iterator as $ptype) {
            $ptype = PluginReservationValue::toArray($ptype);
            $id = PluginReservationValue::toInt($ptype['id'] ?? 0);
            $reservation_types["Peripheral#$id"] = PluginReservationValue::toString($ptype['name'] ?? '');
        }

        return $reservation_types;
    }

    /**
     *
     */
    public static function displayTabContentForAvailableHardware(): void
    {
        if (!Session::haveRightsOr(ReservationItem::$rightname, [READ, ReservationItem::RESERVEANITEM])) {
            return;
        }

        self::restoreSavedForm();
        ['begin' => $begin, 'end' => $end] = self::getSelectedPeriod();

        $plugin_config = new PluginReservationConfig();
        $custom_categories = $plugin_config->getConfigurationValue("custom_categories", 0);
        $filter_selections = PluginReservationFilter::visibleSelections(
            PluginReservationFilter::resolveSelections(
                PluginReservationFilter::getEnabled(),
                PluginReservationValue::toArray($_SESSION['glpi_plugin_reservation_filters'] ?? []),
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
     * @param list<CategoryItemRow> $available_reservationsitem
     *
     * @return list<Category> non-empty categories, see available_items.html.twig
     */
    private static function getItemsInCustomCategories(array $available_reservationsitem): array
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
                    $categories[] = self::getCategory($category_name, 'ti ti-category', PluginReservationCategory::sortItemsByPriority($category_items));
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
            $categories[] = self::getCategory('', 'ti ti-category', $remaining_items);
        }
        return $categories;
    }

    /**
     * @param array<ItemRow|CategoryItemRow> $available_reservationsitem
     *
     * @return list<Category> non-empty categories, see available_items.html.twig
     */
    private static function getItemsInTypesCategories(array $available_reservationsitem): array
    {
        $categories = [];
        foreach (PluginReservationReservation::getReservableTypes() as $itemtype) {
            $type_items = array_filter(
                $available_reservationsitem,
                function ($element) use ($itemtype) {
                    return ($element['itemtype'] == $itemtype);
                },
            );
            if ($type_items !== []) {
                $categories[] = self::getCategory($itemtype::getTypeName(Session::getPluralNumber()), $itemtype::getIcon(), $type_items);
            }
        }
        return $categories;
    }

    /**
     * Get the data needed to display a category of available items
     *
     * @param array<ItemRow|CategoryItemRow> $category_items
     *
     * @return Category
     */
    private static function getCategory(string $category_name, string $icon, array $category_items): array
    {
        $showentity = Session::isMultiEntitiesMode();

        $items = [];
        foreach ($category_items as $reservation_item) {
            $item = getItemForItemtype($reservation_item['itemtype']);
            $item->getFromDB($reservation_item['items_id']);
            $items[] = [
                'id' => $reservation_item['id'],
                'name' => PluginReservationValue::toString($item->fields['name'] ?? ''),
                'url' => $item::getFormURLWithID($item->getID()),
                'comment' => $reservation_item['comment'],
                'entity' => $showentity ? Dropdown::getDropdownName("glpi_entities", $reservation_item["entities_id"]) : '',
                'tooltip' => getToolTipforItem($item),
            ];
        }

        return ['name' => $category_name, 'icon' => $icon, 'items' => $items];
    }
}
