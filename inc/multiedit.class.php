<?php

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access directly to this file");
}

use Glpi\Application\View\TemplateRenderer;
use Glpi\Event;

include_once(__DIR__ . '/includes.php');

class PluginReservationMultiEdit extends CommonDBTM
{
    public function updateMultipleItems($post)
    {
        if (!Session::haveRight("reservation", ReservationItem::RESERVEANITEM)) {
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

        $reservations = [];
        $inputForUpdate = [];

        foreach ($post["resa_ids"] as $resa_id) {
            $resa = new Reservation();
            if (!$resa->getFromDB($resa_id)) {
                return false;
            }

            if (!$resa->can($resa_id, UPDATE)) {
                return false;
            }

            $inputForUpdate = $resa->prepareInputForUpdate([
                'begin' => $post["begin"],
                'end'   => $post["end"],
                'comment'   => $post["comment"],
            ]);

            $reservations[$resa_id] = $resa;
        }

        $updateSuccessful = true;
        foreach ($reservations as $resa_id => $resa_instance) {
            $updateSuccessful &= $resa_instance->update(
                [
                    'id'        => (int) $resa_id,
                    'begin'     => $inputForUpdate["begin"],
                    'end'       => $inputForUpdate["end"],
                    'comment'   => $inputForUpdate["comment"],
                ],
            );
        }

        if ($updateSuccessful) {
            foreach ($reservations as $resa_id => $resa_instace) {
                Event::log(
                    $resa_id,
                    "reservation",
                    4,
                    "inventory",
                    sprintf(__('%1$s updated the reservation %2$s with new dates', 'reservation'), $_SESSION["glpiname"], $resa_id),
                );
                Toolbox::logInFile('reservations_plugin', "multiedit_update : " . $resa_id . "\n", $force = false);
            }

            return true;
        } else {
            // fail to update
            return false;
        }
    }

    public function purgeMultipleItems($post)
    {
        if (!Session::haveRight("reservation", ReservationItem::RESERVEANITEM)) {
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

        foreach ($post["resa_ids"] as $resa_id) {
            $resa = new Reservation();
            if (!$resa->getFromDB($resa_id)) {
                return false;
            }

            $reservations[$resa_id] = $resa;
        }

        $purgeSuccessful = true;
        foreach ($reservations as $resa_id => $resa_instance) {
            $purgeSuccessful &= $resa_instance->delete([
                'id'    => (int) $resa_id,
                'purge' => 'purge',
            ], 1);
        }

        if ($purgeSuccessful) {
            foreach ($reservations as $resa_id => $resa_instance) {
                Event::log(
                    $resa_id,
                    "reservation",
                    4,
                    "inventory",
                    sprintf(__('%1$s purges the reservation for item %2$s', 'reservation'), $_SESSION["glpiname"], $resa_id),
                );
            }

            return true;
        } else {
            // fail to purge
            return false;
        }
    }

    public function showForm($ID, array $option = [])
    {
        global $CFG_GLPI;

        if (!Session::haveRight("reservation", ReservationItem::RESERVEANITEM)) {
            return false;
        }

        if (!isset($ID["ids"]) || !is_array($ID["ids"]) || count($ID["ids"]) < 2) {
            return false;
        }

        $confirmedSameUser = '';
        $confirmedSameBegin = '';
        $confirmedSameEnd = '';
        $mixedComment = '';

        $options = [];
        foreach ($ID["ids"] as $resa_id) {
            $resa = new Reservation();
            if (!$resa->getFromDB($resa_id)) {
                return false;
            }

            if (!$resa->can($resa_id, UPDATE)) {
                return false;
            }

            // check that every resa have the same users_id
            if ($confirmedSameUser == '') {
                $confirmedSameUser = $resa->getField('users_id');
            } else {
                if ($confirmedSameUser != $resa->getField('users_id')) {
                    return false;
                }
            }

            // check that every resa have the same begin date
            if ($confirmedSameBegin == '') {
                $confirmedSameBegin = $resa->getField('begin');
            } else {
                if ($confirmedSameBegin != $resa->getField('begin')) {
                    return false;
                }
            }

            // check that every resa have the same end date
            if ($confirmedSameEnd == '') {
                $confirmedSameEnd = $resa->getField('end');
            } else {
                if ($confirmedSameEnd != $resa->getField('end')) {
                    return false;
                }
            }

            // pick one comment
            if ($mixedComment == '' && !empty($resa->getField('comment'))) {
                $mixedComment = $resa->getField('comment');
            }

            $itemid = $resa->getField('reservationitems_id');

            $options['item'][$itemid] = $itemid;
        }

        // Hardware names
        $items = [];
        $r = new ReservationItem();
        foreach ($options['item'] as $itemID) {
            $r->getFromDB($itemID);
            $type = $r->fields["itemtype"];
            $name = NOT_AVAILABLE;

            if ($item = getItemForItemtype($r->fields["itemtype"])) {
                $type = $item->getTypeName();

                if ($item->getFromDB($r->fields["items_id"])) {
                    $name = $item->getName();
                }
            }

            $items[] = ['type' => $type, 'name' => $name];
        }

        $default_delay = floor((strtotime($confirmedSameEnd) - strtotime($confirmedSameBegin))
            / $CFG_GLPI['time_step'] / MINUTE_TIMESTAMP)
            * $CFG_GLPI['time_step'] * MINUTE_TIMESTAMP;

        $is_owner = $confirmedSameUser == Session::getLoginUserID();

        TemplateRenderer::getInstance()->display('@reservation/multiedit.html.twig', [
            'form_url' => $this->getFormURL(),
            'reservation_ids' => $ID["ids"],
            'items' => $items,
            'users_id' => $confirmedSameUser,
            'user_name' => Dropdown::getDropdownName(User::getTable(), $confirmedSameUser),
            'begin' => $confirmedSameBegin,
            'end' => $confirmedSameEnd,
            'duration' => $default_delay,
            'comment' => $mixedComment,
            'can_purge' => $is_owner || Session::haveRight("reservation", PURGE),
            'can_update' => $is_owner || Session::haveRight("reservation", UPDATE),
        ]);

        return true;
    }
}
