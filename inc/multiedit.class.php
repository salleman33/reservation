<?php

use Glpi\Application\View\TemplateRenderer;
use Glpi\Event;

use function Safe\strtotime;

include_once(__DIR__ . '/includes.php');

class PluginReservationMultiEdit extends CommonDBTM
{
    /**
     * Check that the user can update or purge a reservation: it is theirs, or they have the global right
     *
     * can() is not enough: it also accepts users who can only read the reservations of others.
     */
    private function hasRightOn(Reservation $reservation, int $right): bool
    {
        $is_owner = PluginReservationValue::toInt($reservation->fields['users_id']) === Session::getLoginUserID();
        return $reservation->can($reservation->getID(), $right)
            && ($is_owner || Session::haveRight(Reservation::$rightname, $right));
    }

    /**
     * @param array<mixed> $post
     */
    public function updateMultipleItems(array $post): bool
    {
        if (!Session::haveRight(Reservation::$rightname, ReservationItem::RESERVEANITEM)) {
            return false;
        }

        if (!isset($post["resa_ids"])) {
            return false;
        }
        if (!is_array($post["resa_ids"])) {
            return false;
        }
        if (count($post["resa_ids"]) < 2) {
            return false;
        }

        if (!isset($post["begin"])) {
            return false;
        }
        if (!isset($post["end"])) {
            return false;
        }

        // sent by the form when the reservations have different comments
        $keep_comments = isset($post['replace_comments']) && !$post['replace_comments'];

        $reservations = [];
        $inputForUpdate = [];

        foreach ($post["resa_ids"] as $id) {
            $resa_id = PluginReservationValue::toInt($id);
            $resa = new Reservation();
            if (!$resa->getFromDB($resa_id)) {
                return false;
            }

            if (!$this->hasRightOn($resa, UPDATE)) {
                return false;
            }

            $inputForUpdate = $resa->prepareInputForUpdate([
                'begin' => $post["begin"],
                'end'   => $post["end"],
                'comment'   => PluginReservationValue::toString($post["comment"] ?? ''),
            ]);
            if ($inputForUpdate === false) {
                // the dates are not valid, or the item is already reserved
                return false;
            }

            $reservations[$resa_id] = $resa;
        }

        $updateSuccessful = true;
        foreach ($reservations as $resa_id => $resa_instance) {
            $updateSuccessful = $resa_instance->update(
                [
                    'id'        => $resa_id,
                    'begin'     => $inputForUpdate["begin"],
                    'end'       => $inputForUpdate["end"],
                ] + ($keep_comments ? [] : ['comment' => $inputForUpdate["comment"]]),
            ) && $updateSuccessful;
        }

        if ($updateSuccessful) {
            foreach ($reservations as $resa_id => $resa_instace) {
                Event::log(
                    $resa_id,
                    "reservation",
                    4,
                    "inventory",
                    sprintf(__('%1$s updated the reservation %2$s with new dates', 'reservation'), PluginReservationValue::toString($_SESSION["glpiname"] ?? ''), $resa_id),
                );
                Toolbox::logInFile('reservations_plugin', "multiedit_update : " . $resa_id . "\n");
            }

            return true;
        } else {
            // fail to update
            return false;
        }
    }

    /**
     * @param array<mixed> $post
     */
    public function purgeMultipleItems(array $post): bool
    {
        if (!Session::haveRight(Reservation::$rightname, ReservationItem::RESERVEANITEM)) {
            return false;
        }

        if (!isset($post["resa_ids"])) {
            return false;
        }
        if (!is_array($post["resa_ids"])) {
            return false;
        }
        if (count($post["resa_ids"]) < 2) {
            return false;
        }

        $reservations = [];

        foreach ($post["resa_ids"] as $id) {
            $resa_id = PluginReservationValue::toInt($id);
            $resa = new Reservation();
            if (!$resa->getFromDB($resa_id)) {
                return false;
            }

            // nothing is purged if the user can't purge all the reservations
            if (!$this->hasRightOn($resa, PURGE)) {
                return false;
            }

            $reservations[$resa_id] = $resa;
        }

        $purgeSuccessful = true;
        foreach ($reservations as $resa_id => $resa_instance) {
            $purgeSuccessful = $resa_instance->delete([
                'id'    => $resa_id,
                'purge' => 'purge',
            ], true) && $purgeSuccessful;
        }

        if ($purgeSuccessful) {
            foreach ($reservations as $resa_id => $resa_instance) {
                Event::log(
                    $resa_id,
                    "reservation",
                    4,
                    "inventory",
                    sprintf(__('%1$s purges the reservation for item %2$s', 'reservation'), PluginReservationValue::toString($_SESSION["glpiname"] ?? ''), $resa_id),
                );
            }

            return true;
        } else {
            // fail to purge
            return false;
        }
    }

    /**
     * Show the form which updates several reservations of a user on the same period
     *
     * @param array<mixed> $reservation_ids
     *
     * @return bool false if these reservations can't be updated together
     */
    public function showFormForReservations(array $reservation_ids): bool
    {
        global $CFG_GLPI;

        if (!Session::haveRight(Reservation::$rightname, ReservationItem::RESERVEANITEM)) {
            return false;
        }

        if (count($reservation_ids) < 2) {
            return false;
        }

        $confirmedSameUser = null;
        $confirmedSameBegin = '';
        $confirmedSameEnd = '';
        $comments = [];

        $ids = [];
        $reservationitems_ids = [];
        foreach ($reservation_ids as $id) {
            $resa_id = PluginReservationValue::toInt($id);
            $resa = new Reservation();
            if (!$resa->getFromDB($resa_id)) {
                return false;
            }

            if (!$resa->can($resa_id, UPDATE)) {
                return false;
            }

            $users_id = PluginReservationValue::toInt($resa->fields['users_id']);
            $begin = PluginReservationValue::toString($resa->fields['begin']);
            $end = PluginReservationValue::toString($resa->fields['end']);

            if ($confirmedSameUser === null) {
                $confirmedSameUser = $users_id;
                $confirmedSameBegin = $begin;
                $confirmedSameEnd = $end;
            } elseif ($confirmedSameUser !== $users_id || $confirmedSameBegin !== $begin || $confirmedSameEnd !== $end) {
                // every resa must have the same user and the same dates
                return false;
            }

            $ids[] = $resa_id;
            $itemid = PluginReservationValue::toInt($resa->fields['reservationitems_id']);
            $comments[$itemid] = PluginReservationValue::toString($resa->fields['comment']);
            $reservationitems_ids[$itemid] = $itemid;
        }

        // Hardware names
        $items = [];
        $r = new ReservationItem();
        foreach ($reservationitems_ids as $itemID) {
            $r->getFromDB($itemID);
            $type = PluginReservationValue::toString($r->fields["itemtype"]);
            $name = NOT_AVAILABLE;
            $icon = '';

            $item = getItemForItemtype($type);
            if ($item instanceof CommonDBTM) {
                $type = $item::getTypeName();
                $icon = $item::getIcon();

                if ($item->getFromDB(PluginReservationValue::toInt($r->fields["items_id"]))) {
                    $name = $item->getName();
                }
            }

            $items[] = ['type' => $type, 'name' => $name, 'icon' => $icon, 'comment' => $comments[$itemID]];
        }

        $step = max(1, PluginReservationValue::toInt($CFG_GLPI['time_step'])) * MINUTE_TIMESTAMP;
        $default_delay = intdiv(strtotime($confirmedSameEnd) - strtotime($confirmedSameBegin), $step) * $step;

        $is_owner = $confirmedSameUser == Session::getLoginUserID();

        TemplateRenderer::getInstance()->display('@reservation/multiedit.html.twig', [
            'form_url' => $this->getFormURL(),
            'reservation_ids' => $ids,
            'items' => $items,
            'users_id' => $confirmedSameUser,
            'user_name' => Dropdown::getDropdownName(User::getTable(), $confirmedSameUser),
            'begin' => $confirmedSameBegin,
            'end' => $confirmedSameEnd,
            'duration' => $default_delay,
            // the first comment which is not empty
            'comment' => array_values(array_filter($comments, fn(string $comment): bool => $comment !== ''))[0] ?? '',
            'same_comment' => count(array_unique($comments)) === 1,
            'can_purge' => $is_owner || Session::haveRight(Reservation::$rightname, PURGE),
            'can_update' => $is_owner || Session::haveRight(Reservation::$rightname, UPDATE),
        ]);

        return true;
    }
}
