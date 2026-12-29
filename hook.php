<?php

use Glpi\DBAL\QueryFunction;
use Glpi\DBAL\QuerySubQuery;

use function Safe\json_encode;

/**
 * Install hook
 *
 * @return bool
 */
function plugin_reservation_install()
{
    global $DB, $CFG_GLPI;

    $migration = new Migration(PLUGIN_RESERVATION_VERSION);

    $default_charset   = DBConnection::getDefaultCharset();
    $default_collation = DBConnection::getDefaultCollation();
    $default_key_sign  = DBConnection::getDefaultPrimaryKeySignOption();

    if (!$DB->tableExists("glpi_plugin_reservation_categories")) {
        $query = "CREATE TABLE `glpi_plugin_reservation_categories` (
                `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
                `name` VARCHAR(255) NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE (`name`)
                ) ENGINE=InnoDB  DEFAULT CHARSET={$default_charset} COLLATE={$default_collation}";

        $DB->doQuery($query);
    }

    if (!$DB->tableExists("glpi_plugin_reservation_categories_items")) {
        $query = "CREATE TABLE `glpi_plugin_reservation_categories_items` (
                `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
                `categories_id` int UNSIGNED NOT NULL,
                `reservationitems_id` int UNSIGNED NOT NULL,
                `priority` int(11) NOT NULL,
                PRIMARY KEY (`id`),
                  UNIQUE KEY `unicity` (`reservationitems_id`),
                  KEY `categories_id` (`categories_id`)
                ) ENGINE=InnoDB  DEFAULT CHARSET={$default_charset} COLLATE={$default_collation}";

        $DB->doQuery($query);
    }

    if (!isIndex('glpi_plugin_reservation_categories_items', 'unicity')) { // UPDATE > 3.2.0
        // an item has only one category: remove the assignments to a missing category, then keep the oldest one
        $DB->doQuery("DELETE `ci`
            FROM `glpi_plugin_reservation_categories_items` AS `ci`
            LEFT JOIN `glpi_plugin_reservation_categories` AS `c` ON `c`.`id` = `ci`.`categories_id`
            WHERE `c`.`id` IS NULL OR `c`.`name` = 'zzpluginnotcategorized'");
        $DB->doQuery("DELETE `ci`
            FROM `glpi_plugin_reservation_categories_items` AS `ci`
            INNER JOIN `glpi_plugin_reservation_categories_items` AS `older`
                ON `older`.`reservationitems_id` = `ci`.`reservationitems_id` AND `older`.`id` < `ci`.`id`");

        $migration->addKey('glpi_plugin_reservation_categories_items', 'reservationitems_id', 'unicity', 'UNIQUE');
        $migration->dropKey('glpi_plugin_reservation_categories_items', 'reservationitems_id');
    }

    if ($DB->tableExists('glpi_plugin_reservation_reservations')) { // UPDATE 2.2.0
        $migration->addField(
            'glpi_plugin_reservation_reservations',
            'checkindate',
            'datetime',
            ['null' => true],
        );
    }

    if (!$DB->tableExists("glpi_plugin_reservation_reservations")) { //INSTALL >= 2.0.0
        $query = "CREATE TABLE `glpi_plugin_reservation_reservations` (
                `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
                `reservations_id` int UNSIGNED NOT NULL,
                `baselinedate` timestamp NOT NULL,
                `effectivedate`  timestamp NULL,
                `mailingdate` timestamp NULL,
                `checkindate` timestamp NULL,
                PRIMARY KEY (`id`),
                KEY `reservations_id` (`reservations_id`)
                ) ENGINE=InnoDB  DEFAULT CHARSET={$default_charset} COLLATE={$default_collation}";

        $DB->doQuery($query);
    }

    // 2.2.0
    // mettre une date de checkin pour toutes les reservations precedentes à la date actuelle !
    // $query = "UPDATE glpi_plugin_reservation_reservations
    //          SET checkindate = NOW()
    //          WHERE `begin` <= NOW()
    //          AND effectivedate is null
    //          AND checkindate is null
    //          ";
    // $DB->query($query, $DB->error());

    // add existing reservations if necessary
    $known_reservations = new QuerySubQuery([
        'SELECT' => 'reservations_id',
        'FROM' => 'glpi_plugin_reservation_reservations',
    ]);
    $iterator = $DB->request([
        'SELECT' => 'id',
        'FROM' => 'glpi_reservations',
        'WHERE' => [
            'end' => ['>=', QueryFunction::now()],
            'id' => ['NOT IN', $known_reservations],
        ],
    ]);
    foreach ($iterator as $data) {
        $reservation = new Reservation();
        if ($reservation->getFromDB(PluginReservationValue::toInt(PluginReservationValue::toArray($data)['id'] ?? 0))) {
            plugin_item_add_reservation($reservation);
        }
    }

    if (!$DB->tableExists("glpi_plugin_reservation_configs")) { //INSTALL >= 2.0.0
        $query = "CREATE TABLE `glpi_plugin_reservation_configs` (
               `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
               `name` VARCHAR(255) NOT NULL,
               `value` VARCHAR(255) NOT NULL,
               PRIMARY KEY (`id`),
               UNIQUE (`name`)
               ) ENGINE=InnoDB  DEFAULT CHARSET={$default_charset} COLLATE={$default_collation}";
        $DB->doQuery($query);

        $query = "INSERT INTO `glpi_plugin_reservation_configs` (`name` , `value`)
               VALUES  (\"mode_auto\",0),
                        (\"conflict_action\",\"delete\")";

        $DB->doQuery($query);
    }

    if (!$DB->tableExists('glpi_plugin_reservation_filterdefaults')) {
        $query = "CREATE TABLE `glpi_plugin_reservation_filterdefaults` (
                `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
                `filter_name` varchar(32) NOT NULL,
                `items_id` int UNSIGNED NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `filter_value` (`filter_name`, `items_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation}";
        $DB->doQuery($query);
    }

    $cron = new CronTask();

    if ($cron->getFromDBbyName('PluginReservationTask', 'SurveilleResa')) { // plugin < 2.0.0
        CronTask::unregister("Reservation");
    }

    if (!$cron->getFromDBbyName('PluginReservationTask', 'checkReservations')) {
        CronTask::Register(
            'PluginReservationTask',
            'checkReservations',
            PluginReservationValue::toInt($CFG_GLPI['time_step']) * MINUTE_TIMESTAMP,
            ['param' => 24, 'mode' => 2, 'logs_lifetime' => 10],
        );
    }

    if (!$cron->getFromDBbyName('PluginReservationTask', 'sendMailLateReservations')) {
        CronTask::Register(
            'PluginReservationTask',
            'sendMailLateReservations',
            DAY_TIMESTAMP,
            ['hourmin' => 23, 'hourmax' => 24, 'mode' => 2, 'logs_lifetime' => 30, 'state' => 0],
        );
    }

    // update event to new event type to preserve previous behaviour
    $query = "UPDATE `glpi_notifications`
   SET
      `event` = \"plugin_reservation_conflict_new_user\"
   WHERE
      `event` = \"plugin_reservation_conflit\"
   OR
      `event` = \"plugin_reservation_conflict\"";
    $DB->doQuery($query);

    //execute the whole migration
    $migration->executeMigration();

    return true;
}

/**
 * Uninstall hook
 *
 * @return bool
 */
function plugin_reservation_uninstall()
{
    global $DB;
    $tables = ["glpi_plugin_reservation_reservations", "glpi_plugin_reservation_configs", "glpi_plugin_reservation_categories", "glpi_plugin_reservation_categories_items", "glpi_plugin_reservation_filterdefaults"];
    foreach ($tables as $table) {
        $DB->doQuery("DROP TABLE IF EXISTS `$table`");
    }
    CronTask::unregister("Reservation");
    return true;
}

/**
 * hook : add Plugin reservation when a GLPI reservation is added
 *
 * @return void
 */
function plugin_item_add_reservation(Reservation $reservation)
{
    global $DB;

    $DB->insert('glpi_plugin_reservation_reservations', [
        'reservations_id' => $reservation->fields['id'],
        'baselinedate' => $reservation->fields['end'],
    ]);
    Toolbox::logInFile('reservations_plugin', "plugin_item_add_reservation : " . json_encode($reservation) . "\n");

    $config = new PluginReservationConfig();
    if ($config->getConfigurationValue("checkin", 0) == 1 && $config->getConfigurationValue("auto_checkin", 0) == 1) {
        $time = time();
        $until_auto_checkin = (int) $config->getConfigurationValue("auto_checkin_time", 1) * MINUTE_TIMESTAMP;
        $until = date("Y-m-d H:i:s", $time + $until_auto_checkin);
        if ($reservation->fields['begin'] <= $until) {
            Toolbox::logInFile('reservations_plugin', "auto-checkin enable : reservation " . json_encode($reservation->fields['id']) . " is checkin automatically\n");
            PluginReservationReservation::checkinReservation($reservation->getID());
        }
    }
}

/**
 * hook : update plugin reservation when a GLPI reservation is updated
 *
 * @return void
 */
function plugin_item_update_reservation(Reservation $reservation)
{
    global $DB;

    $end = PluginReservationValue::toString($reservation->fields['end']);

    $iterator = $DB->request([
        'SELECT' => 'effectivedate',
        'FROM' => 'glpi_plugin_reservation_reservations',
        'WHERE' => ['reservations_id' => $reservation->getID()],
    ]);
    // maybe the reservation is over
    $resume = false;
    foreach ($iterator as $data) {
        if ($end >= PluginReservationValue::toString(PluginReservationValue::toArray($data)['effectivedate'] ?? '')) {
            $resume = true;
        }
    }

    if ($resume) {
        $DB->update(
            'glpi_plugin_reservation_reservations',
            [
                'baselinedate' => $end,
                'effectivedate' => 'NULL',
            ],
            [
                'reservations_id' => $reservation->getID(),
            ],
        );
    } else {
        $DB->update(
            'glpi_plugin_reservation_reservations',
            [
                'baselinedate' => $end,
            ],
            [
                'reservations_id' => $reservation->getID(),
            ],
        );
    }
    Toolbox::logInFile('reservations_plugin', "plugin_item_update_reservation : " . json_encode($reservation) . "\n");
}

/**
 * hook : delete Plugin reservation when a GLPI reservation is delete
 *
 * @return void
 */
function plugin_item_purge_reservation(Reservation $reservation)
{
    global $DB;
    Toolbox::logInFile('reservations_plugin', "plugin_item_purge_reservation : " . json_encode($reservation) . "\n");
    $DB->delete(
        'glpi_plugin_reservation_reservations',
        [
            'reservations_id' => $reservation->getID(),
        ],
    );
}
