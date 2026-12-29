<?php

use Glpi\DBAL\QuerySubQuery;
use Glpi\Features\AssignableItemInterface;

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access directly to this file");
}

class PluginReservationFilter
{
    public static function getEnabled(): array
    {
        return [
            'locations_id' => (bool) PluginReservationConfig::getConfigurationValue('filter_locations_enabled', 1),
            'groups_id' => (bool) PluginReservationConfig::getConfigurationValue('filter_groups_enabled', 0),
            'states_id' => (bool) PluginReservationConfig::getConfigurationValue('filter_states_enabled', 0),
        ];
    }

    public static function getDefaults(array $enabled): array
    {
        $defaults = ['locations_id' => [], 'groups_id' => [], 'states_id' => []];
        if (!empty($enabled['locations_id'])) {
            $mode = PluginReservationConfig::getConfigurationValue('filter_locations_default', 'user_location');
            if ($mode === 'fixed') {
                $defaults['locations_id'] = self::getDefaultIds('locations_id');
            } elseif ($mode === 'user_location') {
                $user = User::getById(Session::getLoginUserID());
                $defaults['locations_id'] = self::normalizeIds([$user->fields['locations_id'] ?? 0]);
            }
        }
        if (!empty($enabled['groups_id'])) {
            $mode = PluginReservationConfig::getConfigurationValue('filter_groups_default', 'none');
            if ($mode === 'fixed') {
                $defaults['groups_id'] = self::getDefaultIds('groups_id');
            } elseif ($mode === 'user_groups') {
                Session::loadGroups();
                $defaults['groups_id'] = $_SESSION['glpigroups'] ?? [];
            }
        }
        if (!empty($enabled['states_id'])) {
            $defaults['states_id'] = self::getDefaultIds('states_id');
        }
        return $defaults;
    }

    public static function visibleSelections(array $selections): array
    {
        global $DB;

        foreach (['locations_id' => 'glpi_locations', 'groups_id' => 'glpi_groups', 'states_id' => 'glpi_states'] as $field => $table) {
            $ids = self::normalizeIds($selections[$field] ?? []);
            $selections[$field] = [];
            if ($ids === []) {
                continue;
            }
            $where = ['id' => $ids] + getEntitiesRestrictCriteria($table, '', $_SESSION['glpiactiveentities'], true);
            foreach ($DB->request(['SELECT' => 'id', 'FROM' => $table, 'WHERE' => $where]) as $row) {
                $selections[$field][] = (int) $row['id'];
            }
        }
        return $selections;
    }

    public static function getDefaultIds(string $field): array
    {
        global $DB;

        if (!in_array($field, ['locations_id', 'groups_id', 'states_id'], true)) {
            return [];
        }

        $ids = [];
        foreach (
            $DB->request([
                'SELECT' => 'items_id',
                'FROM' => 'glpi_plugin_reservation_filterdefaults',
                'WHERE' => ['filter_name' => $field],
                'ORDERBY' => 'items_id',
            ]) as $row
        ) {
            $ids[] = (int) $row['items_id'];
        }
        return $ids;
    }

    public static function saveDefaultIds(string $field, $values): void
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

        $where = ['id' => $ids] + getEntitiesRestrictCriteria($tables[$field], '', $_SESSION['glpiactiveentities'], true);
        foreach ($DB->request(['SELECT' => 'id', 'FROM' => $tables[$field], 'WHERE' => $where]) as $row) {
            $DB->insert('glpi_plugin_reservation_filterdefaults', [
                'filter_name' => $field,
                'items_id' => (int) $row['id'],
            ]);
        }
    }

    public static function resolveSelections(array $enabled, ?array $submitted, array $defaults): array
    {
        $selections = [];
        foreach (['locations_id', 'groups_id', 'states_id'] as $field) {
            $values = $submitted === null ? ($defaults[$field] ?? []) : ($submitted[$field] ?? []);
            $selections[$field] = !empty($enabled[$field]) ? self::normalizeIds($values) : [];
        }
        return $selections;
    }

    public static function applyCriteria(array &$criteria, $item, string $table, array $selections): bool
    {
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
                $criteria['WHERE'][] = $matching;
                continue;
            }
            if (!$item->isField($field)) {
                if (!$include_missing) {
                    return false;
                }
                continue;
            }
            $matching = ["$table.$field" => $ids];
            if ($include_unset) {
                $matching = ['OR' => [$matching, ["$table.$field" => null], ["$table.$field" => 0]]];
            }
            $criteria['WHERE'][] = $matching;
        }
        return true;
    }

    public static function normalizeIds($values): array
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
