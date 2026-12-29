<?php

use Glpi\DBAL\QueryExpression;

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access directly to this file");
}

include_once(__DIR__ . '/includes.php');

class PluginReservationCategory extends CommonDBTM
{
    /**
     * @param $nb  integer  for singular or plural
     **/
    public static function getTypeName($nb = 0)
    {
        return _n('Category', 'Categories', $nb, 'reservation');
    }

    /**
     * @return array categories of items
     */
    public static function getCategoriesNames($filters = [])
    {
        global $DB;

        $res = [];
        // $categories_table = PluginReservationCategory::getTable();
        $categories_table = getTableForItemType(__CLASS__);

        // $where = "WHERE " . $categories_table . ".reservations_id = " . $reservation_table . ".id";
        $where = '';
        // foreach ($filters as $filter) {
        //    $where .= " AND " . $filter;
        // }

        $query = "SELECT name
             FROM $categories_table
             $where
             ORDER BY lower(name)";

        // Toolbox::logInFile('reservations_plugin', "QUERY  : ".$query."\n", $force = false);

        if ($result = $DB->doQuery($query)) {
            if ($DB->numrows($result) > 0) {
                while ($row = $DB->fetchAssoc($result)) {
                    $res[] = $row['name'];
                }
            }
        }
        return $res;
    }

    /**
     * add a category in database
     */
    private function addCategory($name)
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
    private function deleteCategory($name)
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
     * @return array list of reservation items like [{"id":"1","comment":"Windows 10","name":"computer 1","entities_id":"0","category_name":"Windows","category_id":"11","items_priority":"1","items_id":"1","itemtype":"Computer"}{...}{...}],
     */
    public static function getReservationItems($begin = '', $end = '', $available = false, $optional = [])
    {
        global $DB, $CFG_GLPI;

        if (isset($_SESSION['glpi_saved']['PluginReservationMenu'])) {
            $_POST = $_SESSION['glpi_saved']['PluginReservationMenu'];
        }

        $filter_is_active = true;
        if (isset($optional["filter_is_active"])) {
            $filter_is_active = $optional["filter_is_active"];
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
                'LEFT JOIN' =>  [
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
                ],
                'WHERE'        => [
                    "$itemtable.is_deleted" => 0,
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
            if ($begin != '' && $end != '') {
                $criteria['LEFT JOIN']['glpi_reservations'] = [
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
                $criteria['WHERE'][] = ['glpi_reservationitems.is_active' => '1'];
            }
            if ($available) {
                $criteria['WHERE'][] = ['glpi_reservations.id' => null];
            }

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

            if (!PluginReservationFilter::applyCriteria($criteria, $item, $itemtable, $optional['availability_filters'] ?? [])) {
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
     * Sort the items of a category in the order chosen in the configuration
     *
     * @param array $items items of a single category, from getReservationItems()
     */
    public static function sortItemsByPriority(array $items): array
    {
        usort($items, fn($a, $b) => $a['items_priority'] <=> $b['items_priority']);
        return $items;
    }

    /**
     * Apply config defined in $_POST
     */
    public function applyCategoriesConfig($POST)
    {
        $categories = [];
        $items = [];
        foreach ($POST as $key => $val) {
            if (preg_match('/^category_([a-zA-Z0-9]+)$/', $key, $match)) {
                array_push($categories, $val);
            }
        }

        $this->updateCategories($categories);
    }

    /**
     * update categories in database
     * @param string[] $next_config [optiona] array of categories like ["cat1", "cat2" ]
     */
    private function updateCategories($next_config = [])
    {
        $previous_config = $this->getCategoriesNames();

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
     */
    public function applyCategoryItem($POST)
    {
        global $DB;

        $items = json_decode($POST['categoryItems'] ?? '', true);
        if (!is_array($items['selected'] ?? null) || !is_array($items['removed'] ?? null)) {
            Session::addMessageAfterRedirect(
                __s('The form has not been received completely, nothing has been saved', 'reservation'),
                false,
                ERROR,
            );
            return;
        }

        if (!$this->getFromDBByCrit(['name' => $POST['configCategoryItems']])) {
            Session::addMessageAfterRedirect(
                __s('This category does not exist anymore, nothing has been saved', 'reservation'),
                false,
                ERROR,
            );
            return;
        }

        $removed_items = array_map('intval', $items['removed']);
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
            if (!$this->assignItem((int) $reservationitems_id, $index + 1)) {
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

        $categories_id = $item->fields['categories_id'];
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
