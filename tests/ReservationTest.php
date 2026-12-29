<?php

namespace GlpiPlugin\Reservation\Tests;

use PluginReservationReservation;
use Reservation;
use ReservationItem;
use Session;

final class ReservationTest extends ReservationTestCase
{
    /**
     * @return int[] ids of the items available between the dates
     */
    private function getAvailableIds(string $begin, string $end): array
    {
        return array_column(
            PluginReservationReservation::getAvailablesItems($this->date($begin), $this->date($end)),
            'id',
        );
    }

    public function testPluginFollowsTheReservation(): void
    {
        $reservation = $this->createReservation($this->createReservableComputer('pc'), '+1 day', '+2 days');

        $data = $this->getPluginData($reservation);
        $this->assertNotNull($data);
        $this->assertSame($reservation->fields['end'], $data['baselinedate']);
        $this->assertNull($data['effectivedate']);
        $this->assertNull($data['checkindate']);

        $new_end = $this->date('+3 days');
        $this->assertTrue($reservation->update(['id' => $reservation->getID(), 'end' => $new_end]));
        $this->assertSame($new_end, $this->getPluginData($reservation)['baselinedate'] ?? null);

        $this->assertTrue($reservation->delete(['id' => $reservation->getID()], true));
        $this->assertNull($this->getPluginData($reservation));
    }

    public function testReservedItemIsNotAvailable(): void
    {
        $item = $this->createReservableComputer('pc');
        $reservation = $this->createReservation($item, '+1 day', '+2 days');

        $this->assertNotContains($item, $this->getAvailableIds('+30 hours', '+3 days'));
        $this->assertContains($item, $this->getAvailableIds('+3 days', '+4 days'));
        // back to back reservations are allowed
        $this->assertContains($item, $this->getAvailableIds($reservation->fields['end'], '+3 days'));
    }

    public function testCheckoutMakesTheItemAvailable(): void
    {
        $item = $this->createReservableComputer('pc');
        $reservation = $this->createReservation($item, '-1 hour', '+2 hours');
        $this->assertNotContains($item, $this->getAvailableIds('+1 hour', '+2 hours'));

        $this->assertTrue(PluginReservationReservation::checkoutReservation($reservation->getID()));

        $this->assertNotNull($this->getPluginData($reservation)['effectivedate'] ?? null);
        $this->assertContains($item, $this->getAvailableIds('+1 hour', '+2 hours'));
    }

    public function testCheckinStartsTheReservation(): void
    {
        $reservation = $this->createReservation($this->createReservableComputer('pc'), '+1 hour', '+2 hours');

        $this->assertTrue(PluginReservationReservation::checkinReservation($reservation->getID()));

        $this->assertNotNull($this->getPluginData($reservation)['checkindate'] ?? null);
        $this->assertTrue($reservation->getFromDB($reservation->getID()));
        $this->assertLessThanOrEqual(date('Y-m-d H:i:s'), $reservation->fields['begin']);
    }

    public function testAutomaticCheckin(): void
    {
        $this->setConfig('checkin', '1');
        $this->setConfig('auto_checkin', '1');
        $this->setConfig('auto_checkin_time', '10');

        $soon = $this->createReservation($this->createReservableComputer('a'), '+5 minutes', '+2 hours');
        $later = $this->createReservation($this->createReservableComputer('b'), '+1 hour', '+2 hours');

        $this->assertNotNull($this->getPluginData($soon)['checkindate'] ?? null);
        $this->assertNull($this->getPluginData($later)['checkindate'] ?? null);
    }

    public function testAddItemCreatesAReservationOnTheSamePeriod(): void
    {
        $other_item = $this->createReservableComputer('b');
        $reservation = $this->createReservation($this->createReservableComputer('a'), '+1 day', '+2 days');

        $this->assertTrue(PluginReservationReservation::addItemToResa($other_item, $reservation->getID()));

        $added = new Reservation();
        $this->assertTrue($added->getFromDBByCrit(['reservationitems_id' => $other_item]));
        foreach (['begin', 'end', 'users_id'] as $field) {
            $this->assertSame($reservation->fields[$field], $added->fields[$field]);
        }
    }

    public function testSwitchItemReplacesTheItem(): void
    {
        $item = $this->createReservableComputer('a');
        $other_item = $this->createReservableComputer('b');
        $reservation = $this->createReservation($item, '+1 day', '+2 days');

        $this->assertTrue(PluginReservationReservation::switchItemToResa($other_item, $reservation->getID()));

        $this->assertTrue($reservation->getFromDB($reservation->getID()));
        $this->assertSame($other_item, $reservation->fields['reservationitems_id']);
        $this->assertContains($item, $this->getAvailableIds('+1 day', '+2 days'));
    }

    /**
     * The installation registers the reservations made before the plugin
     */
    public function testInstallAddsTheMissingReservations(): void
    {
        global $DB;

        $reservation = $this->createReservation($this->createReservableComputer('a'), '+1 day', '+2 days');
        $other = $this->createReservation($this->createReservableComputer('b'), '+1 day', '+2 days');
        $DB->delete('glpi_plugin_reservation_reservations', ['reservations_id' => $reservation->getID()]);

        $this->assertTrue(plugin_reservation_install());

        $this->assertSame($reservation->fields['end'], $this->getPluginData($reservation)['baselinedate'] ?? null);
        $this->assertNotNull($this->getPluginData($other));
    }

    public function testOnlyTheOwnerAndAdministratorsManageAReservation(): void
    {
        $user = getItemByTypeName('User', 'normal', true);
        $own = $this->createReservation($this->createReservableComputer('a'), '+1 day', '+2 days', $user)->getID();
        $other = $this->createReservation($this->createReservableComputer('b'), '+1 day', '+2 days')->getID();

        // administrator
        $this->assertTrue(PluginReservationReservation::canManage($own));
        $this->assertTrue(PluginReservationReservation::canManage($other));
        $this->assertFalse(PluginReservationReservation::canManage(0));

        $this->login('normal');
        Session::changeActiveEntities('all');
        $_SESSION['glpiactiveprofile'][Reservation::$rightname] = READ | ReservationItem::RESERVEANITEM;
        $this->assertTrue(PluginReservationReservation::canManage($own));
        $this->assertFalse(PluginReservationReservation::canManage($other));

        $this->setConfig('only_ckeckin_own', '0');
        $this->assertTrue(PluginReservationReservation::canManage($other));
    }
}
