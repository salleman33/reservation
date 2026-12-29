<?php

use Glpi\Application\View\TemplateRenderer;

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access directly to this file");
}

include_once(__DIR__ . '/includes.php');

class PluginReservationConfig extends CommonDBTM
{
    public static function getConfigurationValue($name, $defaultValue = 0)
    {
        global $DB;
        $query = "SELECT * FROM glpi_plugin_reservation_configs WHERE `name`='" . $name . "'";
        $value = $defaultValue;
        if ($result = $DB->doQuery($query)) {
            if ($DB->numrows($result) > 0) {
                while ($row = $DB->fetchAssoc($result)) {
                    $value = $row['value'];
                }
            }
        }
        return $value;
    }

    /**
     * @param string $name
     * @param mixed $value nothing is saved if it is empty, or is not a single value
     */
    public function setConfigurationValue($name, $value = '')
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

    public function setMailAutomaticAction($value = 1)
    {
        global $DB;

        $query = "UPDATE `glpi_crontasks` SET state='" . $value . "' WHERE name = 'sendMailLateReservations'";
        $DB->doQuery($query) or die($DB->error());
    }

    public function showForm($ID, array $option = [])
    {
        if ($ID === 1) {
            $this->mainConfigView();
        }
        if ($ID === 2) {
            $this->categoryConfigView($option[0]);
        }
        return true;
    }

    private function categoryConfigView($category)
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

    private function mainConfigView()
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
