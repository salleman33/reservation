<?php

use Glpi\Application\View\TemplateRenderer;
use Glpi\Exception\Http\NotFoundHttpException;

use function Safe\strtotime;

// Check if the user is allowed to go here
$config = new PluginReservationConfig();
$read_make_access = $config->getConfigurationValue("read_make_access");
$access = [CREATE, UPDATE, DELETE];

if ($read_make_access) {
    $access = [READ, ReservationItem::RESERVEANITEM, CREATE, UPDATE, DELETE];
}

Session::checkRightsOr(Reservation::$rightname, $access);

$self = PluginReservationValue::toString($_SERVER['PHP_SELF'] ?? '');
if (Session::getCurrentInterface() == "helpdesk") {
    Html::helpHeader(__('Simplified interface'), $self, PluginReservationValue::toString($_SESSION["glpiname"] ?? ''));
} else {
    Html::header(PluginReservationMenu::getTypeName(Session::getPluralNumber()), $self, "plugins", "pluginreservationmenu", "reservation");
}

// Check if plugin is activated...
$plugin = new Plugin();
if (!$plugin->isInstalled('reservation') || !$plugin->isActivated('reservation')) {
    throw new NotFoundHttpException();
}

PluginReservationMenu::forgetSavedForm();

$form_dates = PluginReservationMenu::getDefaultPeriod();

foreach (['date_begin' => 'begin', 'date_end' => 'end'] as $field => $limit) {
    foreach ([$_POST, $_GET] as $input) {
        if (isset($input[$field])) {
            $date = DateTime::createFromFormat("Y-m-d H:i:s", PluginReservationValue::toString($input[$field]));
            if ($date !== false) {
                $form_dates[$limit] = $date->format("Y-m-d H:i:s");
            }
        }
    }
    if (isset($_POST[$field])) {
        PluginReservationMenu::saveForm();
    }
}
foreach (['nextday' => DAY_TIMESTAMP, 'previousday' => -DAY_TIMESTAMP] as $field => $offset) {
    if (isset($_POST[$field]) || isset($_GET[$field])) {
        PluginReservationMenu::saveForm();
        $form_dates = PluginReservationMenu::getDayPeriod(strtotime(PluginReservationMenu::getSelectedPeriod()['begin']) + $offset);
    }
}
if (isset($_GET['reset'])) {
    unset($_SESSION['glpi_plugin_reservation_form_dates']);
    PluginReservationMenu::forgetSavedForm();
}
if (isset($_POST['add_item_to_reservation'])) {
    $form_dates = PluginReservationMenu::getSelectedPeriod();
    PluginReservationMenu::saveForm();
    $reservation_id = PluginReservationValue::toInt($_POST['add_item_to_reservation']);
    if (PluginReservationReservation::canManage($reservation_id)) {
        PluginReservationReservation::addItemToResa(PluginReservationValue::toInt($_POST['add_item'] ?? 0), $reservation_id);
    } else {
        Session::addMessageAfterRedirect(__s("You don't have permission to perform this action."), false, ERROR);
    }
}
if (isset($_POST['switch_item_to_reservation'])) {
    $form_dates = PluginReservationMenu::getSelectedPeriod();
    PluginReservationMenu::saveForm();
    $reservation_id = PluginReservationValue::toInt($_POST['switch_item_to_reservation']);
    if (PluginReservationReservation::canManage($reservation_id)) {
        PluginReservationReservation::switchItemToResa(PluginReservationValue::toInt($_POST['switch_item'] ?? 0), $reservation_id);
    } else {
        Session::addMessageAfterRedirect(__s("You don't have permission to perform this action."), false, ERROR);
    }
}
if (isset($_SESSION['glpi_plugin_reservation_change_in_progress'])) {
    $form_dates = PluginReservationMenu::getSelectedPeriod();
    unset($_SESSION['glpi_plugin_reservation_change_in_progress']);
}

$_SESSION['glpi_plugin_reservation_form_dates'] = $form_dates;
if (isset($_POST['submit'])) {
    PluginReservationMenu::saveForm();
}

$reservation_types = PluginReservationMenu::getReservationTypes();
$enabled_filters = PluginReservationFilter::getEnabled();
$submitted_filters = null;
if (isset($_POST['reservation_filter_form'])) {
    $submitted_filters = $_POST;
} elseif (!isset($_GET['reset']) && ($_POST !== [] || isset($_GET['nextday']) || isset($_GET['previousday'])) && isset($_SESSION['glpi_plugin_reservation_filters'])) {
    $submitted_filters = PluginReservationValue::toArray($_SESSION['glpi_plugin_reservation_filters']);
}
$filter_defaults = $submitted_filters === null ? PluginReservationFilter::getDefaults($enabled_filters) : [];
$filter_selections = PluginReservationFilter::visibleSelections(
    PluginReservationFilter::resolveSelections($enabled_filters, $submitted_filters, $filter_defaults),
);
$_SESSION['glpi_plugin_reservation_filters'] = $filter_selections;

TemplateRenderer::getInstance()->display('@reservation/dates_forms.html.twig', [
    'reservation_types' => $reservation_types,
    'form_dates' => $form_dates,
    'enabled_filters' => $enabled_filters,
    'filter_selections' => $filter_selections,
]);

$menu = new PluginReservationMenu();
// $menu->showFormDate();
$menu->display();

if (Session::getCurrentInterface() == "helpdesk") {
    Html::helpFooter();
} else {
    Html::footer();
}
