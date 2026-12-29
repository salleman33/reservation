<?php

use Glpi\DBAL\QuerySubQuery;
use Glpi\Features\AssignableItemInterface;

class PluginReservationFilter
{
    /**
     * @return array<string, bool> state of the filter of each field
     */
    public static function getEnabled(): array
    {
        return [
            'locations_id' => (bool) PluginReservationConfig::getConfigurationValue('filter_locations_enabled', 1),
            'groups_id' => (bool) PluginReservationConfig::getConfigurationValue('filter_groups_enabled', 0),
            'states_id' => (bool) PluginReservationConfig::getConfigurationValue('filter_states_enabled', 0),
        ];
    }

    /**
     * @param array<string, bool> $enabled
     *
     * @return array<string, list<int>> ids selected in each field until the user submits the form
     */
    public static function getDefaults(array $enabled): array
    {
        $defaults = ['locations_id' => [], 'groups_id' => [], 'states_id' => []];
        if (!empty($enabled['locations_id'])) {
            $mode = PluginReservationConfig::getConfigurationValue('filter_locations_default', 'user_location');
            if ($mode === 'fixed') {
                $defaults['locations_id'] = self::getDefaultIds('locations_id');
            } elseif ($mode === 'user_location') {
                $user = new User();
                if ($user->getFromDB((int) Session::getLoginUserID())) {
                    $defaults['locations_id'] = self::normalizeIds([$user->fields['locations_id']]);
                }
            }
        }
        if (!empty($enabled['groups_id'])) {
            $mode = PluginReservationConfig::getConfigurationValue('filter_groups_default', 'none');
            if ($mode === 'fixed') {
                $defaults['groups_id'] = self::getDefaultIds('groups_id');
            } elseif ($mode === 'user_groups') {
                Session::loadGroups();
                $defaults['groups_id'] = self::normalizeIds($_SESSION['glpigroups'] ?? []);
            }
        }
        if (!empty($enabled['states_id'])) {
            $defaults['states_id'] = self::getDefaultIds('states_id');
        }
        return $defaults;
    }

    /**
     * Remove the ids that the user can't see
     *
     * @param array<string, list<int>> $selections
     *
     * @return array<string, list<int>>
     */
    public static function visibleSelections(array $selections): array
    {
        global $DB;

        foreach (['locations_id' => 'glpi_locations', 'groups_id' => 'glpi_groups', 'states_id' => 'glpi_states'] as $field => $table) {
            $ids = self::normalizeIds($selections[$field] ?? []);
            if ($ids === []) {
                $selections[$field] = [];
                continue;
            }
            $where = ['id' => $ids] + getEntitiesRestrictCriteria($table, '', Session::getActiveEntities(), true);
            $selections[$field] = self::getColumn($DB->request(['SELECT' => 'id', 'FROM' => $table, 'WHERE' => $where]), 'id');
        }
        return $selections;
    }

    /**
     * @return list<int>
     */
    public static function getDefaultIds(string $field): array
    {
        global $DB;

        if (!in_array($field, ['locations_id', 'groups_id', 'states_id'], true)) {
            return [];
        }

        return self::getColumn($DB->request([
            'SELECT' => 'items_id',
            'FROM' => 'glpi_plugin_reservation_filterdefaults',
            'WHERE' => ['filter_name' => $field],
            'ORDERBY' => 'items_id',
        ]), 'items_id');
    }

    /**
     * Get the ids found in a column of a query
     *
     * @return list<int>
     */
    private static function getColumn(DBmysqlIterator $rows, string $column): array
    {
        $ids = [];
        foreach ($rows as $row) {
            $ids[] = PluginReservationValue::toInt(PluginReservationValue::toArray($row)[$column] ?? 0);
        }
        return $ids;
    }

    public static function saveDefaultIds(string $field, mixed $values): void
    {
        global $DB;

        $tables = ['locations_id' => 'glpi_locations', 'groups_id' => 'glpi_groups', 'states_id' => 'glpi_states'];
        if (!isset($tables[$field])) {
            return;
        }

        $ids = self::normalizeIds($values);
        $DB->delete('glpi_plugin_reservation_filterdefaults', ['filter_name' => $field]);
        if ($ids === []) {
            return;
        }

        $where = ['id' => $ids] + getEntitiesRestrictCriteria($tables[$field], '', Session::getActiveEntities(), true);
        $visible_ids = self::getColumn($DB->request(['SELECT' => 'id', 'FROM' => $tables[$field], 'WHERE' => $where]), 'id');
        foreach ($visible_ids as $id) {
            $DB->insert('glpi_plugin_reservation_filterdefaults', [
                'filter_name' => $field,
                'items_id' => $id,
            ]);
        }
    }

    /**
     * @param array<string, bool> $enabled
     * @param array<mixed>|null $submitted null if the form has not been submitted
     * @param array<string, list<int>> $defaults
     *
     * @return array<string, list<int>>
     */
    public static function resolveSelections(array $enabled, ?array $submitted, array $defaults): array
    {
        $selections = [];
        foreach (['locations_id', 'groups_id', 'states_id'] as $field) {
            $values = $submitted === null ? ($defaults[$field] ?? []) : ($submitted[$field] ?? []);
            $selections[$field] = !empty($enabled[$field]) ? self::normalizeIds($values) : [];
        }
        return $selections;
    }

    /**
     * Get the conditions to add to the WHERE clause of a query on the items of a type
     *
     * @param array<string, list<int>> $selections
     *
     * @return list<array<mixed>>|null null if no item of this type can match
     */
    public static function getCriteria(CommonDBTM $item, string $table, array $selections): ?array
    {
        $criteria = [];
        foreach (['locations_id', 'groups_id', 'states_id'] as $field) {
            $ids = self::normalizeIds($selections[$field] ?? []);
            if ($ids === []) {
                continue;
            }
            $prefix = ['locations_id' => 'filter_locations', 'groups_id' => 'filter_groups', 'states_id' => 'filter_states'][$field];
            $include_unset = PluginReservationConfig::getConfigurationValue($prefix . '_unset', 'exclude') === 'include';
            $include_missing = PluginReservationConfig::getConfigurationValue($prefix . '_missing', 'exclude') === 'include';
            if ($field === 'groups_id' || $field === 'locations_id') {
                $expanded = $ids;
                foreach ($ids as $id) {
                    $expanded = array_merge($expanded, getSonsOf($field === 'groups_id' ? 'glpi_groups' : 'glpi_locations', $id));
                }
                $ids = self::normalizeIds($expanded);
            }
            if ($field === 'groups_id' && $item instanceof AssignableItemInterface) {
                $matching = [
                    "$table.id" => new QuerySubQuery([
                        'SELECT' => 'items_id',
                        'FROM' => Group_Item::getTable(),
                        'WHERE' => [
                            'itemtype' => $item::class,
                            'type' => Group_Item::GROUP_TYPE_NORMAL,
                            'groups_id' => $ids,
                        ],
                    ]),
                ];
                if ($include_unset) {
                    $assigned = new QuerySubQuery([
                        'SELECT' => 'items_id',
                        'FROM' => Group_Item::getTable(),
                        'WHERE' => [
                            'itemtype' => $item::class,
                            'type' => Group_Item::GROUP_TYPE_NORMAL,
                            'groups_id' => ['>', 0],
                            'NOT' => ['items_id' => null],
                        ],
                    ]);
                    $matching = ['OR' => [$matching, ["$table.id" => ['NOT IN', $assigned]]]];
                }
                $criteria[] = $matching;
                continue;
            }
            if (!$item->isField($field)) {
                if (!$include_missing) {
                    return null;
                }
                continue;
            }
            $matching = ["$table.$field" => $ids];
            if ($include_unset) {
                $matching = ['OR' => [$matching, ["$table.$field" => null], ["$table.$field" => 0]]];
            }
            $criteria[] = $matching;
        }
        return $criteria;
    }

    /**
     * @return list<int> valid ids found in the values, without duplicates
     */
    public static function normalizeIds(mixed $values): array
    {
        if (!is_array($values)) {
            return [];
        }

        $ids = [];
        foreach ($values as $value) {
            $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id !== false) {
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }
}
