<?php

use Glpi\Event;

use function Safe\preg_match;
use function Safe\strtotime;

/**
 *
 */
class PluginReservationTask extends CommonDBTM
{
    public static function addEvents(NotificationTargetReservation $target): void
    {
        $target->events['plugin_reservation_conflict_new_user'] = __("Reservation Conflict When Extended, new user (plugin)", "reservation");
        $target->events['plugin_reservation_conflict_previous_user'] = __("Reservation Conflict When Extended, previous user (plugin)", "reservation");
        $target->events['plugin_reservation_expiration'] = __("User Reservation Expired (plugin)", "reservation");
        $target->events['plugin_reservation_not_checkin'] = __("User Reservation Not Checkin (plugin)", "reservation");
        $target->events['plugin_reservation_checkin'] = __("Reservation Checkin (plugin)", "reservation");
    }

    public static function addData(NotificationTargetReservation $target): void
    {
        $target->data['##reservation.otheruser##'] = "";
        if (isset($target->options['other_user_id'])) {
            $user_tmp = new User();
            if ($user_tmp->getFromDB(PluginReservationValue::toInt($target->options['other_user_id']))) {
                $target->data['##reservation.otheruser##'] = $user_tmp->getName();
            }
        }
    }

    public static function addTarget(NotificationTargetReservation $target): void
    {
        $target->addTagToList(['tag' => 'reservation.otheruser',
            'label' => __('Writer'),
            'value' => true,
        ]);
        // can't be done in GLPI 9.4
        //'events' => ['plugin_reservation_conflict_new_user','plugin_reservation_conflict_previous_user']]);
    }

    /**
     * @return array{description?: string, parameter?: string}
     */
    public static function cronInfo(string $name): array
    {
        switch ($name) {
            case "checkReservations":
                return ['description' => __('Watch Reservations', 'reservation') . " (" . __('plugin') . ")"];
            case "sendMailLateReservations":
                return ['description' => __('Send an e-mail to users with expired reservations', 'reservation') . " (" . __('plugin') . ")"];
        }
        return [];
    }

    /**
     * Execute 1 task manage by the plugin
     *
     * @param CronTask $task for log / stat
     *
     * @return int
     *    >0 : done
     *    <0 : to be run again (not finished)
     *     0 : nothing to do
     */
    public static function cronCheckReservations(CronTask $task): int
    {
        $count = 0;
        $count += self::checkExpiration($task);
        $count += self::checkGone($task);
        $task->setVolume($count);
        return $count;
    }

    public static function checkGone(CronTask $task): int
    {
        $return = 0;

        $config = new PluginReservationConfig();
        if ($config->getConfigurationValue("checkin", 0) == 0) {
            return $return;
        }
        if ($config->getConfigurationValue("checkin_action", 2) == 0) {
            return $return;
        }

        $time = time();
        $time -= ($time % MINUTE_TIMESTAMP);
        $timeout = (int) $config->getConfigurationValue("checkin_timeout") * HOUR_TIMESTAMP;
        $since = date("Y-m-d H:i:s", $time - $timeout);
        $task->log("Since : " . $since);

        $reservations_list = PluginReservationReservation::getAllReservations([
            ['begin' => ['<=', $since]],
            ['effectivedate' => null],
            ['checkindate' => null],
        ]);
        foreach ($reservations_list as $res) {
            $reservation = new Reservation();
            if (!$reservation->getFromDB($res['reservations_id'])) {
                continue;
            }
            $item_name = self::getItemName($reservation);

            if ($config->getConfigurationValue("checkin_action", 2) == 2) {
                $task->log(
                    sprintf(
                        __('Deleting reservation (check in) : %1$s on item %2$s', 'reservation'),
                        $res['reservations_id'],
                        $item_name,
                    ),
                );
                $reservation->delete(['id' => $res['reservations_id']]);
            }
            NotificationEvent::raiseEvent('plugin_reservation_not_checkin', $reservation);
            $return++;
        }
        return $return;
    }

    private static function getItemName(Reservation $reservation): string
    {
        $item = PluginReservationReservation::getReservedItem($reservation);
        return $item === null ? NOT_AVAILABLE : PluginReservationValue::toString($item->fields['name'] ?? '');
    }

    public static function checkExpiration(CronTask $task): int
    {
        global $DB, $CFG_GLPI;
        $return = 0;

        $time = time();
        $time -= ($time % MINUTE_TIMESTAMP);
        $config = new PluginReservationConfig();
        $extension_time = $config->getConfigurationValue("extension_time", 'default');
        if ($extension_time === 'default') {
            $delay = PluginReservationValue::toInt($CFG_GLPI['time_step']) * MINUTE_TIMESTAMP;
        } else {
            $delay = (int) $extension_time * HOUR_TIMESTAMP;
        }
        $end = date("Y-m-d H:i:s", $time + $delay);
        $task->log(sprintf(__('Until : %1$s', 'reservation'), $end));

        $reservations_list = PluginReservationReservation::getAllReservations([
            ['end' => ['<=', $end]],
            ['effectivedate' => null],
        ]);

        foreach ($reservations_list as $res) {
            $reservation = new Reservation();
            if (!$reservation->getFromDB($res['reservations_id'])) {
                // occur when current reservation has been deleted because it conflicts with another
                continue;
            }

            // bug with GLPI 9.4 ?
            // $task->log(__('Extending reservation', 'reservation') . " : " . $res['reservations_id']);
            $task->log(sprintf(__('Extending reservation : %1$s', 'reservation'), $res['reservations_id']));

            $item_name = self::getItemName($reservation);

            $conflict_reservations = PluginReservationReservation::getAllReservations([
                ['begin' => ['>=', $reservation->fields['end']]],
                ['begin' => ['<=', $end]],
                ['effectivedate' => null],
                ['reservationitems_id' => $res['reservationitems_id']],
            ]);

            $DB->update('glpi_reservations', ['end' => $end], ['id' => $res['reservations_id']]);
            if (count($conflict_reservations) == 0) {
                $task->log(sprintf(__('no conflict reservation !', 'reservation')));
            }

            foreach ($conflict_reservations as $conflict) {
                $conflict_reservation = new Reservation();
                $conflict_reservation->getFromDB($conflict['reservations_id']);
                $formatName = getUserName($conflict['users_id']);

                // same user ?
                if ($conflict['users_id'] == $res['users_id']) {
                    $task->log(sprintf(__('%1$s created a new reservation for the same item : %2$s', 'reservation'), $formatName, $item_name));
                    $extension_counter = 0;
                    $new_comment = $res['comment'];
                    $current_counter = [];
                    if (preg_match('/.*\(\(extension : ([0-9]+)\)\)$/', $new_comment, $current_counter)) {
                        $extension_counter = PluginReservationValue::toInt($current_counter[1]);
                        $new_comment = str_replace("((extension : $extension_counter))", '', $new_comment);
                    }

                    $new_comment .= " ((extension : " . ++$extension_counter . "))";
                    $new_comment .= $conflict['comment'];

                    $DB->update(
                        'glpi_reservations',
                        ['end' => $conflict['end'], 'comment' => $new_comment],
                        ['id' => $res['reservations_id']],
                    );
                    $DB->update(
                        'glpi_plugin_reservation_reservations',
                        ['baselinedate' => $conflict['end']],
                        ['reservations_id' => $res['reservations_id']],
                    );
                    $task->log(sprintf(__('Deleting reservation %1$s on item %2$s because a new reservation is made by same user'), $conflict['reservations_id'], $item_name));
                    $conflict_reservation->delete(['id' => $conflict['reservations_id']]);
                    continue;
                } else {
                    $task->log(
                        sprintf(
                            __('conflit for reservation %1$s on item %2$s used by %3$s (from %4$s to %5$s)', 'reservation'),
                            $conflict['reservations_id'],
                            $item_name,
                            $formatName,
                            date("d-m-Y \à H:i:s", strtotime($conflict['begin'])),
                            date("d-m-Y \à H:i:s", strtotime($conflict['end'])),
                        ),
                    );
                }
                $PluginReservationConfig = new PluginReservationConfig();
                $conflict_action = $PluginReservationConfig->getConfigurationValue("conflict_action");
                switch ($conflict_action) {
                    case "delete":
                        $task->log(sprintf(__('Deleting reservation %1$s on item %2$s', 'reservation'), $conflict['reservations_id'], $item_name));
                        $conflict_reservation->delete(['id' => $conflict['reservations_id']]);
                        NotificationEvent::raiseEvent('plugin_reservation_conflict_new_user', $conflict_reservation, ['other_user_id' => $res['users_id']]);
                        NotificationEvent::raiseEvent('plugin_reservation_conflict_previous_user', $reservation, ['other_user_id' => $conflict['users_id']]);
                        break;
                    case "delay":
                        $end_plus_epsilon = date("Y-m-d H:i:s", $time + $delay + intdiv($delay, 2));
                        if ($conflict['end'] <= $end_plus_epsilon) {
                            $task->log(sprintf(__('Could not delay reservation %1$s on item %2$s', 'reservation'), $conflict['reservations_id'], $item_name));
                            $conflict_reservation->delete(['id' => $conflict['reservations_id']]);
                            NotificationEvent::raiseEvent('plugin_reservation_conflict_new_user', $conflict_reservation, ['other_user_id' => $res['users_id']]);
                            NotificationEvent::raiseEvent('plugin_reservation_conflict_previous_user', $reservation, ['other_user_id' => $conflict['users_id']]);
                            break;
                        }
                        $DB->update('glpi_reservations', ['begin' => $end], ['id' => $conflict['reservations_id']]);
                        $task->log(sprintf(__('Delaying reservation %1$s on item %2$s', 'reservation'), $conflict['reservations_id'], $item_name));
                        break;
                }
            }
            $return++;
        }
        return $return;
    }

    public static function cronSendMailLateReservations(CronTask $task): int
    {
        $res = self::sendMailLateReservations($task);
        $task->setVolume($res);
        return $res;
    }

    public static function sendMailLateReservations(CronTask $task): int
    {
        $result = 0;

        $time = time();
        $time -= ($time % MINUTE_TIMESTAMP);
        $now = date("Y-m-d H:i:s", $time);

        $errlocale = setlocale(LC_TIME, 'fr_FR.utf8', 'fra');
        if (!$errlocale) {
            $task->log("setlocale failed");
        }

        $reservations_list = PluginReservationReservation::getAllReservations([
            ['baselinedate' => ['<', $now]],
            ['effectivedate' => null],
        ]);

        foreach ($reservations_list as $reservation) {
            $resObj = new Reservation();
            $resObj->getFromDB($reservation['reservations_id']);
            if (NotificationEvent::raiseEvent('plugin_reservation_expiration', $resObj)) {
                $task->setVolume($result++);
                $logtext = sprintf(__('Sending e-mail for reservation %1$s', 'reservation'), $reservation['reservations_id']);
                $logtext = $logtext . sprintf(__('Expected return time was : %1$s'), $reservation['baselinedate']);
                $task->log($logtext);
                Event::log($reservation['reservations_id'], "Reservation", 4, "inventory", __('Sending an e-mail', 'reservation'));
            } else {
                $task->log(__('Could not send notification', 'reservation'));
            }
        }
        return $result;
    }
}
