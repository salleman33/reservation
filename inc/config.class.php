<?php

use Glpi\Application\View\TemplateRenderer;

include_once(__DIR__ . '/includes.php');

class PluginReservationConfig extends CommonDBTM
{
    /**
     * @return int|string the saved value, which is always a string, or the default one
     */
    public static function getConfigurationValue(string $name, int|string $defaultValue = 0): int|string
    {
        global $DB;

        foreach ($DB->request(['FROM' => 'glpi_plugin_reservation_configs', 'WHERE' => ['name' => $name]]) as $row) {
            return PluginReservationValue::toString(PluginReservationValue::toArray($row)['value'] ?? '');
        }
        return $defaultValue;
    }

    /**
     * @param string $name
     * @param mixed $value nothing is saved if it is empty, or is not a single value
     */
    public function setConfigurationValue($name, $value = ''): void
    {
        global $DB;

        if (is_scalar($value) && $value != '') {
            // a single query, as another user may create the same option at the same time
            // VALUES() is deprecated in MySQL 8, and MariaDB does not support its replacement
            $name = $DB->escape($name);
            $value = $DB->escape((string) $value);
            $DB->doQuery("INSERT INTO `glpi_plugin_reservation_configs` (`name`, `value`)
                VALUES ('$name', '$value')
                ON DUPLICATE KEY UPDATE `value` = '$value'");
        }
    }

    /**
     * Save the way late reservations e-mails are sent, and enable or disable the automatic action accordingly
     *
     * @param mixed $value 1 for automatic, 0 for manual, nothing is changed for any other value
     */
    public function setMailMode(mixed $value): void
    {
        $mode = is_scalar($value) ? (string) $value : '';
        if (!in_array($mode, ['0', '1'], true)) {
            return;
        }
        $this->setMailAutomaticAction((int) $mode);
        $this->setConfigurationValue('mode_auto', $mode);
    }

    /**
     * @param int $value state of the automatic action which sends the e-mails: 1 to enable it, 0 to disable it
     */
    public function setMailAutomaticAction(int $value = 1): void
    {
        global $DB;

        $DB->update('glpi_crontasks', ['state' => $value], ['name' => 'sendMailLateReservations']);
    }

    /**
     * @param int $ID 1 for the main page, 2 for the page of a category
     * @param array<string, mixed> $options category: name of the category
     */
    public function showForm($ID, array $options = [])
    {
        if ($ID === 1) {
            $this->mainConfigView();
        }
        if ($ID === 2) {
            $this->categoryConfigView(PluginReservationValue::toString($options['category'] ?? ''));
        }
        return true;
    }

    private function categoryConfigView(string $category): void
    {
        $all_reservation_items = PluginReservationCategory::getReservationItems('', '', false, ["filter_is_active" => false]);
        $available_items = array_filter(
            $all_reservation_items,
            function ($element) {
                return ($element['category_name'] === 'zzpluginnotcategorized' || is_null($element['category_name']));
            },
        );
        $selected_items = array_filter(
            $all_reservation_items,
            function ($element) use ($category) {
                return ($element['category_name'] === $category);
            },
        );

        TemplateRenderer::getInstance()->display('@reservation/config_category.html.twig', [
            'form_url' => $this->getFormURL(),
            'category' => $category,
            'available_items' => $available_items,
            'selected_items' => PluginReservationCategory::sortItemsByPriority($selected_items),
        ]);
    }

    private function mainConfigView(): void
    {
        // default values of the options shown in the form
        $config = [
            'extension_time' => 'default',
            'mode_auto' => 0,
            'conflict_action' => 0,
            'read_make_access' => 0,
            'only_ckeckin_own' => 1,
            'checkin' => 0,
            'checkin_timeout' => 1,
            'checkin_action' => 2,
            'auto_checkin' => 0,
            'auto_checkin_time' => 1,
            'tabmine' => 0,
            'tabcurrent' => 1,
            'tabcoming' => 0,
            'custom_categories' => 0,
            'use_items_types' => 0,
            'tooltip' => 0,
            'comment' => 0,
            'location' => 0,
            'serial' => 0,
            'inventory' => 0,
            'group' => 0,
            'man_model' => 0,
            'status' => 0,
            'filter_locations_enabled' => 1,
            'filter_locations_default' => 'user_location',
            'filter_locations_unset' => 'exclude',
            'filter_locations_missing' => 'exclude',
            'filter_groups_enabled' => 0,
            'filter_groups_default' => 'none',
            'filter_groups_unset' => 'exclude',
            'filter_groups_missing' => 'exclude',
            'filter_states_enabled' => 0,
            'filter_states_unset' => 'exclude',
            'filter_states_missing' => 'exclude',
        ];
        foreach ($config as $name => $default) {
            $config[$name] = $this->getConfigurationValue($name, $default);
        }

        $default_ids = [];
        foreach (['locations_id', 'groups_id', 'states_id'] as $field) {
            $default_ids[$field] = PluginReservationFilter::getDefaultIds($field);
        }

        TemplateRenderer::getInstance()->display('@reservation/config.html.twig', [
            'form_url' => $this->getFormURL(),
            'config' => $config,
            'default_ids' => $default_ids,
            'categories' => array_diff(PluginReservationCategory::getCategoriesNames(), ['zzpluginnotcategorized']),
        ]);
    }
}
