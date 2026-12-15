<?php

include_once(__DIR__ . '/../inc/includes.php');

$plugin = new Plugin();
if ($plugin->isActivated("reservation")) {
    $PluginReservationConfig = new PluginReservationConfig();
    Session::checkRightsOr("config", [CREATE, UPDATE, DELETE]);

    if (isset($_POST['reservation_filter_config'])) {
        $PluginReservationConfig->setConfigurationValue('filter_locations_enabled', ($_POST['filter_locations_enabled'] ?? '') === '1' ? '1' : '0');
        $PluginReservationConfig->setConfigurationValue('filter_groups_enabled', ($_POST['filter_groups_enabled'] ?? '') === '1' ? '1' : '0');
        $PluginReservationConfig->setConfigurationValue('filter_states_enabled', ($_POST['filter_states_enabled'] ?? '') === '1' ? '1' : '0');
        $location_mode = $_POST['filter_locations_default'] ?? 'user_location';
        if (!is_string($location_mode) || !in_array($location_mode, ['none', 'fixed', 'user_location'], true)) {
            $location_mode = 'user_location';
        }
        $PluginReservationConfig->setConfigurationValue('filter_locations_default', $location_mode);
        $group_mode = $_POST['filter_groups_default'] ?? 'none';
        if (!is_string($group_mode) || !in_array($group_mode, ['none', 'fixed', 'user_groups'], true)) {
            $group_mode = 'none';
        }
        $PluginReservationConfig->setConfigurationValue('filter_groups_default', $group_mode);
        foreach (['filter_locations_unset', 'filter_locations_missing', 'filter_groups_unset', 'filter_groups_missing', 'filter_states_unset', 'filter_states_missing'] as $name) {
            $policy = $_POST[$name] ?? 'exclude';
            $PluginReservationConfig->setConfigurationValue($name, $policy === 'include' ? 'include' : 'exclude');
        }
        PluginReservationFilter::saveDefaultIds('locations_id', $_POST['filter_default_locations'] ?? []);
        PluginReservationFilter::saveDefaultIds('groups_id', $_POST['filter_default_groups'] ?? []);
        PluginReservationFilter::saveDefaultIds('states_id', $_POST['filter_default_states'] ?? []);
    }

    if (isset($_POST["mode_auto"])) {
        $PluginReservationConfig->setMailAutomaticAction($_POST["mode_auto"]);
        $PluginReservationConfig->setConfigurationValue("mode_auto", $_POST["mode_auto"]);
    }
    if (isset($_POST["extension_time"])) {
        $PluginReservationConfig->setConfigurationValue("extension_time", $_POST["extension_time"]);
    }
    if (isset($_POST["conflict_action"])) {
        $PluginReservationConfig->setConfigurationValue("conflict_action", $_POST["conflict_action"]);
    }
    if (isset($_POST["read_make_access"])) {
        $PluginReservationConfig->setConfigurationValue("read_make_access", $_POST["read_make_access"]);
    }
    if (isset($_POST["only_ckeckin_own"])) {
        $PluginReservationConfig->setConfigurationValue("only_ckeckin_own", $_POST["only_ckeckin_own"]);
    }
    if (isset($_POST["checkin"])) {
        $PluginReservationConfig->setConfigurationValue("checkin", $_POST["checkin"]);
        $PluginReservationConfig->setConfigurationValue("checkin_timeout", $_POST["checkin_timeout"]);
        $PluginReservationConfig->setConfigurationValue("checkin_action", $_POST["checkin_action"]);
        $PluginReservationConfig->setConfigurationValue("auto_checkin", $_POST["auto_checkin"]);
        $PluginReservationConfig->setConfigurationValue("auto_checkin_time", $_POST["auto_checkin_time"]);
    }
    if (isset($_POST["custom_categories"])) {
        $PluginReservationConfig->setConfigurationValue("custom_categories", $_POST["custom_categories"]);
    }
    if (isset($_POST["use_items_types"])) {
        $PluginReservationConfig->setConfigurationValue("use_items_types", $_POST["use_items_types"]);
    }
    if (isset($_POST['configCategoriesForm'])) {
        $PluginReservationCategory = new PluginReservationCategory();
        $PluginReservationCategory->applyCategoriesConfig($_POST);
    }
    if (isset($_POST['configCategoryItems'])) {
        $PluginReservationCategory = new PluginReservationCategory();
        $PluginReservationCategory->applyCategoryItem($_POST);
    }


    $toolTipConfig = ["tooltip", "comment", "location", "serial", "inventory", "group", "man_model", "status"];
    foreach ($toolTipConfig as $config) {
        if (isset($_POST[$config])) {
            $PluginReservationConfig->setConfigurationValue($config, $_POST[$config]);
        }
    }

    $tabConfig = ["tabmine", "tabcurrent", "tabcoming"];
    foreach ($tabConfig as $config) {
        if (isset($_POST[$config])) {
            $PluginReservationConfig->setConfigurationValue($config, $_POST[$config]);
        }
    }

    Html::header(PluginReservationReservation::getTypeName(2), '', "plugins", "Reservation");
    if (isset($_POST['configCategorySubmit'])) {
        $PluginReservationConfig->showForm(2, [$_POST['configCategorySubmit']]);
    } else {
        $PluginReservationConfig->showForm(1);
    }

    Html::footer();
} else {
    Html::header(__('Setup'), '', "config", "plugins");
    echo "<div class='center'><br><br>"
        . "<img src=\"" . $CFG_GLPI["root_doc"] . "/pics/warning.png\" alt='warning'><br><br>";
    echo "<b>" . __('Please activate the plugin', 'reservation') . "</b></div>";
    Html::footer();
}
