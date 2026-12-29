<?php

use Symfony\Component\HttpFoundation\Response;

// Check if plugin is activated...
$plugin = new Plugin();
if (!$plugin->isInstalled('reservation') || !$plugin->isActivated('reservation')) {
    return new Response('', 401);
}


// Check if the user is allowed to go here
$config = new PluginReservationConfig();
$read_make_access = $config->getConfigurationValue("read_make_access");
$access = [CREATE, UPDATE, DELETE];

if ($read_make_access) {
    $access = [READ, ReservationItem::RESERVEANITEM, CREATE, UPDATE, DELETE, PURGE];
}

if (!Session::haveRightsOr(Reservation::$rightname, $access)) {
    return new Response('', 401);
}

if (isset($_GET['mailuser'])) {
    $success = PluginReservationReservation::sendMail(PluginReservationValue::toInt($_GET['mailuser']));
    return new Response('', $success ? 200 : 500);
}
if (isset($_GET['checkout'])) {
    $reservation_id = PluginReservationValue::toInt($_GET['checkout']);
    if (!PluginReservationReservation::canManage($reservation_id)) {
        return new Response('', 403);
    }
    $success = PluginReservationReservation::checkoutReservation($reservation_id);
    return new Response('', $success ? 200 : 500);
}
if (isset($_GET['checkin'])) {
    $reservation_id = PluginReservationValue::toInt($_GET['checkin']);
    if (!PluginReservationReservation::canManage($reservation_id)) {
        return new Response('', 403);
    }
    $success = PluginReservationReservation::checkinReservation($reservation_id);
    return new Response('', $success ? 200 : 500);
}

if (isset($_GET['change_in_progress'])) {
    $_SESSION['glpi_plugin_reservation_change_in_progress'] = true;
    return new Response('', 200);
}

return new Response('', 400);
