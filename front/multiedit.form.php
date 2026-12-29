<?php

use Glpi\Exception\Http\NotFoundHttpException;

// Reservation plugin includes
include_once(__DIR__ . '/../inc/includes.php');

$plugin = new Plugin();
if ($plugin->isActivated("reservation")) {
    $PluginReservationMultiEdit = new PluginReservationMultiEdit();

    // Check if the user is allowed to go here
    $config = new PluginReservationConfig();
    $read_make_access = $config->getConfigurationValue("read_make_access");
    $access = [CREATE, UPDATE, DELETE, PURGE];

    if ($read_make_access) {
        $access = [READ, CREATE, UPDATE, DELETE, PURGE];
    }

    Session::checkRightsOr(Reservation::$rightname, $access);

    Html::header(PluginReservationMultiEdit::getTypeName(2), PluginReservationValue::toString($_SERVER['PHP_SELF'] ?? ''), "plugins", "pluginreservationmenu", "reservation");

    // Handle form submit : update
    if (isset($_POST["update"])) {
        $dates = PluginReservationValue::toArray($_POST['resa'] ?? []);
        Toolbox::manageBeginAndEndPlanDates($dates);
        if (Session::haveRight(Reservation::$rightname, UPDATE) || (Session::getLoginUserID() == $_POST["users_id"])) {
            $PluginReservationMultiEdit->updateMultipleItems([
                'begin' => $dates['begin'] ?? null,
                'end' => $dates['end'] ?? null,
            ] + $_POST);

            Html::redirect(PluginReservationMenu::getSearchURL());
        }
    }

    // Handle form submit : purge
    if (isset($_POST["purge"])) {
        if (Session::haveRight(Reservation::$rightname, PURGE) || (Session::getLoginUserID() == $_POST["users_id"])) {
            $PluginReservationMultiEdit->purgeMultipleItems($_POST);

            Html::redirect(PluginReservationMenu::getSearchURL());
        }
    }

    // Show form
    if (isset($_GET["ids"]) && is_array($_GET["ids"]) && count($_GET["ids"]) >= 2) {
        if (!$PluginReservationMultiEdit->showFormForReservations($_GET["ids"])) {
            Html::redirect(PluginReservationMenu::getSearchURL());
        }
    } else {
        Html::back();
    }
    Html::footer();
} else {
    // GLPI does not load the templates of an inactive plugin
    throw new NotFoundHttpException();
}
