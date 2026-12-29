<?php

use Glpi\DBAL\QueryExpression;
use Safe\Exceptions\JsonException;

use function Safe\json_decode;
use function Safe\preg_match;

include_once(__DIR__ . '/includes.php');

/**
 * @phpstan-type CategoryItemRow array{
 *     id: int,
 *     items_id: int,
 *     itemtype: class-string<CommonDBTM>,
 *     name: string,
 *     comment: string,
 *     entities_id: int,
 *     otherserial: string,
 *     location: int|null,
 *     is_active: int,
 *     category_name: string|null,
 *     category_id: int|null,
 *     items_priority: int|null
 * }
 */
class PluginReservationCategory extends CommonDBTM
{
    /**
     * @param int $nb for singular or plural
     **/
    public static function getTypeName($nb = 0)
    {
        return _n('Category', 'Categories', $nb, 'reservation');
    }

    /**
     * @return list<string> names of the categories, in alphabetical order
     */
    public static function getCategoriesNames(): array
    {
        global $DB;

        $names = [];
        $iterator = $DB->request([
            'SELECT' => 'name',
            'FROM' => self::getTable(),
            'ORDERBY' => new QueryExpression('LOWER(' . $DB::quoteName('name') . ')'),
        ]);
        foreach ($iterator as $row) {
            $names[] = PluginReservationValue::toString(PluginReservationValue::toArray($row)['name'] ?? '');
        }
        return $names;
    }

    /**
     * add a category in database
     */
    private function addCategory(string $name): void
    {
        global $DB;
        $categories_table = getTableForItemType(__CLASS__);

        $DB->insert(
            $categories_table,
            [
                'name' => $name,
            ],
        );
    }

    /**
     * delete a category in database
     */
    private function deleteCategory(string $name): void
    {
        global $DB;
        $categories_table = getTableForItemType(__CLASS__);
        $this->getFromDBByCrit(['name' => $name]);

        $items = new PluginReservationCategory_Item();
        $items_table = $items->getTable();

        $DB->delete(
            $items_table,
            [
                'categories_id' => $this->getId(),
            ],
        );

        $DB->delete(
            $categories_table,
            [
                'name' => $name,
            ],
        );
    }

    /**
     * get reservation items merged with their category configs (id, name, priority)
     * @param string $begin [optional] begin date, to get only the items reserved or available on a period
     * @param string $end [optional] end date
     * @param bool $available true to get only the items available on the period
     * @param array{filter_is_active?: bool, availability_filters?: array<string, list<int>>} $optional
     * @return list<CategoryItemRow>
     */
    public static function getReservationItems(string $begin = '', string $end = '', bool $available = false, array $optional = []): array
    {
        global $DB;

        PluginReservationMenu::restoreSavedForm();

        $filter_is_active = $optional["filter_is_active"] ?? true;
        $result = [];

        foreach (PluginReservationReservation::getReservableTypes() as $itemtype) {
            $item = getItemForItemtype($itemtype);
            $itemtable = getTableForItemType($itemtype);
            $itemname  = $item::getNameField();
            $otherserial = new QueryExpression("''", 'otherserial');
            if ($item->isField('otherserial')) {
                $otherserial = "$itemtable.otherserial AS otherserial";
            }
            $has_location = $item->isField('locations_id');
            $location = $has_location ? 'glpi_locations.id AS location' : new QueryExpression('NULL AS ' . $DB::quoteName('location'));
            $categories_table = getTableForItemType(__CLASS__);
            $category_items_table = getTableForItemType("PluginReservationCategory_Item");


            $criteria = [
                'SELECT' => [
                    'glpi_reservationitems.id',
                    'glpi_reservationitems.comment',
                    "$itemtable.$itemname AS name",
                    "$itemtable.entities_id AS entities_id",
                    $otherserial,
                    $location,
                    "$categories_table.name AS category_name",
                    "$categories_table.id AS category_id",
                    "$category_items_table.priority AS items_priority",
                    'glpi_reservationitems.items_id AS items_id',
                    'glpi_reservationitems.is_active',
                ],
                'FROM'   => ReservationItem::getTable(),
                'INNER JOIN'   => [
                    $itemtable  => [
                        'ON'  => [
                            'glpi_reservationitems' => 'items_id',
                            $itemtable              => 'id',
                            [
                                'AND' => [
                                    'glpi_reservationitems.itemtype' => $itemtype,
                                ],
                            ],
                        ],
                    ],
                ],
                'WHERE'        => [
                    "$itemtable.is_deleted" => 0,
                ] + getEntitiesRestrictCriteria($itemtable, '', Session::getActiveEntities(), $item->maybeRecursive()),
                'ORDERBY'      => [
                    "$itemtable.entities_id",
                    "$itemtable.$itemname",
                ],
            ];
            $joins = [
                $category_items_table  => [
                    'ON'  => [
                        'glpi_reservationitems' => 'id',
                        $category_items_table => 'reservationitems_id',
                    ],
                ],
                $categories_table => [
                    'ON' => [
                        $category_items_table => 'categories_id',
                        $categories_table => 'id',
                    ],
                ],
            ];
            $where = [];
            if ($has_location) {
                $joins['glpi_locations'] = [
                    'ON' => [
                        $itemtable => 'locations_id',
                        'glpi_locations' => 'id',
                    ],
                ];
            }
            if ($begin != '' && $end != '') {
                $joins['glpi_reservations'] = [
                    'ON'  => [
                        'glpi_reservationitems'  => 'id',
                        'glpi_reservations'  => 'reservationitems_id', [
                            'AND' => [
                                'glpi_reservations.end'    => ['>', $begin],
                                'glpi_reservations.begin'  => ['<', $end],
                            ],
                        ],
                    ],
                ];
            }
            if ($filter_is_active) {
                $where[] = ['glpi_reservationitems.is_active' => '1'];
            }
            if ($available) {
                $where[] = ['glpi_reservations.id' => null];
            }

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

            $filter_criteria = PluginReservationFilter::getCriteria($item, $itemtable, $optional['availability_filters'] ?? []);
            if ($filter_criteria === null) {
                continue;
            }

            $criteria['LEFT JOIN'] = $joins;
            $criteria['WHERE'] = array_merge($criteria['WHERE'], $where, $filter_criteria);
            foreach ($DB->request($criteria) as $row) {
                $row = PluginReservationValue::toArray($row);
                $result[] = PluginReservationReservation::getItemRow($row, $itemtype) + [
                    'is_active' => PluginReservationValue::toInt($row['is_active'] ?? 0),
                    'category_name' => PluginReservationValue::toNullableString($row['category_name'] ?? null),
                    'category_id' => PluginReservationValue::toNullableInt($row['category_id'] ?? null),
                    'items_priority' => PluginReservationValue::toNullableInt($row['items_priority'] ?? null),
                ];
            }
        }
        return $result;
    }

    /**
     * Sort the items of a category in the order chosen in the configuration
     *
     * @param array<CategoryItemRow> $items items of a single category, from getReservationItems()
     *
     * @return list<CategoryItemRow>
     */
    public static function sortItemsByPriority(array $items): array
    {
        usort($items, fn($a, $b) => $a['items_priority'] <=> $b['items_priority']);
        return $items;
    }

    /**
     * Apply config defined in $_POST
     *
     * @param array<mixed> $POST
     */
    public function applyCategoriesConfig(array $POST): void
    {
        $categories = [];
        foreach ($POST as $key => $val) {
            if (preg_match('/^category_([a-zA-Z0-9]+)$/', (string) $key)) {
                $categories[] = PluginReservationValue::toString($val);
            }
        }

        $this->updateCategories($categories);
    }

    /**
     * update categories in database
     * @param string[] $next_config [optional] array of categories like ["cat1", "cat2" ]
     */
    private function updateCategories(array $next_config = []): void
    {
        $previous_config = self::getCategoriesNames();

        foreach (array_diff($next_config, $previous_config) as $to_add) {
            // Toolbox::logInFile('reservations_plugin', "category to Add : ".json_encode($toAdd)."\n", $force = false);
            $this->addCategory($to_add);
        }
        foreach (array_diff($previous_config, $next_config) as $to_delete) {
            // Toolbox::logInFile('reservations_plugin', "category to Delete : ".json_encode($toDelete)."\n", $force = false);
            $this->deleteCategory($to_delete);
        }
    }

    /**
     * Apply config of items in custom categories defined in $_POST
     *
     * The form may have been loaded before another change: only the items that the user took out
     * of the category are removed from it, and items of other categories are left untouched.
     *
     * @param array<mixed> $POST
     */
    public function applyCategoryItem(array $POST): void
    {
        global $DB;

        try {
            $items = json_decode(PluginReservationValue::toString($POST['categoryItems'] ?? ''), true);
        } catch (JsonException) {
            $items = null;
        }
        if (
            !is_array($items)
            || !is_array($items['selected'] ?? null)
            || !is_array($items['removed'] ?? null)
        ) {
            Session::addMessageAfterRedirect(
                __s('The form has not been received completely, nothing has been saved', 'reservation'),
                false,
                ERROR,
            );
            return;
        }

        if (!$this->getFromDBByCrit(['name' => PluginReservationValue::toString($POST['configCategoryItems'] ?? '')])) {
            Session::addMessageAfterRedirect(
                __s('This category does not exist anymore, nothing has been saved', 'reservation'),
                false,
                ERROR,
            );
            return;
        }

        $removed_items = array_map(PluginReservationValue::toInt(...), $items['removed']);
        if ($removed_items !== []) {
            $DB->delete(
                PluginReservationCategory_Item::getTable(),
                [
                    'categories_id' => $this->getID(),
                    'reservationitems_id' => $removed_items,
                ],
            );
        }

        $has_conflict = false;
        foreach (array_values($items['selected']) as $index => $reservationitems_id) {
            if (!$this->assignItem(PluginReservationValue::toInt($reservationitems_id), $index + 1)) {
                $has_conflict = true;
            }
        }

        if ($has_conflict) {
            Session::addMessageAfterRedirect(
                __s('Some items have been assigned to another category in the meantime, they have not been moved', 'reservation'),
                false,
                WARNING,
            );
        }
    }

    /**
     * Assign an item to this category, or update its priority if it is already in it
     *
     * @return bool false if the item belongs to another category
     */
    private function assignItem(int $reservationitems_id, int $priority): bool
    {
        global $DB;

        $table = PluginReservationCategory_Item::getTable();
        $item = new PluginReservationCategory_Item();
        $criteria = ['reservationitems_id' => $reservationitems_id];

        if (!$item->getFromDBByCrit($criteria)) {
            try {
                $DB->insert($table, $criteria + ['categories_id' => $this->getID(), 'priority' => $priority]);
                return true;
            } catch (RuntimeException $e) {
                // an item has only one category (unique key): another user may just have assigned it
                if (!$item->getFromDBByCrit($criteria)) {
                    throw $e;
                }
            }
        }

        $categories_id = PluginReservationValue::toInt($item->fields['categories_id']);
        if ($categories_id != $this->getID()) {
            $category = new self();
            if ($category->getFromDB($categories_id) && $category->fields['name'] !== 'zzpluginnotcategorized') {
                return false;
            }
            // the item is shown as available: its category has been deleted, or means "no category"
        }

        $DB->update(
            $table,
            ['categories_id' => $this->getID(), 'priority' => $priority],
            ['id' => $item->getID(), 'categories_id' => $categories_id],
        );

        // false if another user took the item just before the update
        return $item->getFromDBByCrit($criteria + ['categories_id' => $this->getID()]);
    }
}
