<?php

namespace GlpiPlugin\Reservation\Tests;

use Computer;
use PluginReservationMenu;
use PluginReservationReservation;
use ReservationItem;

final class MenuTest extends ReservationTestCase
{
    private function selectPeriod(string $begin, string $end): void
    {
        $_SESSION['glpi_plugin_reservation_form_dates'] = ['begin' => $this->date($begin), 'end' => $this->date($end)];
    }

    /**
     * @param int $number position of the tab, from 1
     */
    private function getTab(int $number): string
    {
        ob_start();
        PluginReservationMenu::displayTabContentForItem(new PluginReservationMenu(), $number);
        return (string) ob_get_clean();
    }

    public function testTabsShowTheReservationsOfThePeriod(): void
    {
        $this->setConfig('tabmine', '1');
        $this->setConfig('tabcoming', '1');
        $this->selectPeriod('now', '+1 day');
        $tech = getItemByTypeName('User', 'tech', true);
        $this->createReservation($this->createReservableComputer('mine now'), '-1 hour', '+2 hours');
        $this->createReservation($this->createReservableComputer('tech now'), '-1 hour', '+2 hours', $tech);
        $this->createReservation($this->createReservableComputer('tech later'), '+3 days', '+4 days', $tech);

        // the items which are not reserved are also listed, to replace the reserved one
        $is_reserved = fn(string $tab, string $name): bool => str_contains($tab, '">' . $name . '</a>');

        $this->assertSame([true, false, false], array_map(fn($name) => $is_reserved($this->getTab(1), $name), ['mine now', 'tech now', 'tech later']));
        $this->assertSame([true, true, false], array_map(fn($name) => $is_reserved($this->getTab(2), $name), ['mine now', 'tech now', 'tech later']));
        $this->assertSame([true, true, true], array_map(fn($name) => $is_reserved($this->getTab(3), $name), ['mine now', 'tech now', 'tech later']));
    }

    public function testReservationsOnTheSamePeriodAreGrouped(): void
    {
        $this->selectPeriod('now', '+1 day');
        foreach (['a', 'b', 'c'] as $name) {
            $this->createReservation($this->createReservableComputer($name), '+1 hour', '+2 hours');
        }
        $this->createReservation($this->createReservableComputer('d'), '+1 hour', '+3 hours');

        $tab = $this->getTab(1);
        $this->assertSame(1, substr_count($tab, 'multiedit.form.php'));
        $this->assertStringContainsString('<td class="showIfMultiEditEnabled" rowspan="3">', $tab);
    }

    public function testGroupIsNotSplitByAnotherReservation(): void
    {
        $this->selectPeriod('now', '+1 day');
        $this->createReservation($this->createReservableComputer('a'), '+1 hour', '+2 hours');
        $this->createReservation($this->createReservableComputer('b'), '+1 hour', '+3 hours');
        $this->createReservation($this->createReservableComputer('c'), '+1 hour', '+2 hours');

        $this->assertStringContainsString('<td class="showIfMultiEditEnabled" rowspan="2">', $this->getTab(1));
    }

    public function testGroupShowsDifferentCommentsAndReturnDates(): void
    {
        global $DB;

        $this->selectPeriod('now', '+1 day');
        $first = $this->createReservation($this->createReservableComputer('a'), '+1 hour', '+2 hours');
        $second = $this->createReservation($this->createReservableComputer('b'), '+1 hour', '+2 hours');
        $this->assertStringContainsString('<td rowspan="2" class="reservation-comment', $this->getTab(1));

        $this->assertTrue($first->update(['id' => $first->getID(), 'comment' => 'first comment']));
        $this->assertTrue($second->update(['id' => $second->getID(), 'comment' => 'second comment']));
        // a late reservation extended until the end of the other one
        $DB->update('glpi_plugin_reservation_reservations', ['baselinedate' => '2020-02-03 04:05:00'], ['reservations_id' => $second->getID()]);

        $tab = $this->getTab(1);
        $this->assertStringContainsString('first comment', $tab);
        $this->assertStringContainsString('second comment', $tab);
        $this->assertStringContainsString('04:05', $tab);
        // still a group
        $this->assertStringContainsString('<td class="showIfMultiEditEnabled" rowspan="2">', $tab);
    }

    public function testStateAndActionsOfTheReservations(): void
    {
        $this->setConfig('checkin', '1');
        $this->selectPeriod('now', '+1 day');
        $this->createReservation($this->createReservableComputer('late'), '-3 hours', '-1 hour');
        $id = $this->createReservation($this->createReservableComputer('current'), '-1 hour', '+2 hours')->getID();
        $this->selectPeriod('-1 day', '+1 day');

        $tab = $this->getTab(1);
        $this->assertSame(1, substr_count($tab, 'reservation-late'));
        foreach (['checkin', 'checkout'] as $action) {
            // the cell is updated by sendReservationAction() in tools.js
            $this->assertStringContainsString('data-reservation-cell="' . $action . '-' . $id . '"', $tab);
            $this->assertStringContainsString('data-reservation-action="' . $action . '" data-reservation-id="' . $id . '"', $tab);
        }
        $this->assertStringContainsString('name="add_item_to_reservation" value="' . $id . '"', $tab);
        $this->assertStringContainsString('name="switch_item_to_reservation" value="' . $id . '"', $tab);
    }

    public function testCommentsAreShownAsRichText(): void
    {
        $this->selectPeriod('now', '+1 day');
        $reservation = $this->createReservation($this->createReservableComputer('pc'), '+1 hour', '+2 hours');
        $this->assertTrue($reservation->update([
            'id' => $reservation->getID(),
            'comment' => '<p>for <strong>training</strong></p><script>alert(1)</script>',
        ]));

        $tab = $this->getTab(1);
        $this->assertStringContainsString('<strong>training</strong>', $tab);
        $this->assertStringNotContainsString('alert(1)', $tab);
    }

    public function testNoReservation(): void
    {
        $this->selectPeriod('+100 days', '+101 days');
        $this->assertStringContainsString('No reservation for this period', $this->getTab(1));
    }

    public function testReservationOfADeletedItemIsNotShown(): void
    {
        global $DB;

        $this->selectPeriod('now', '+1 day');
        $deleted = $this->createReservableComputer('deleted');
        $this->createReservation($deleted, '-1 hour', '+2 hours');
        $this->createReservation($this->createReservableComputer('kept'), '-1 hour', '+2 hours');

        // the hardware has been removed without its reservations
        $item = new ReservationItem();
        $this->assertTrue($item->getFromDB($deleted));
        $DB->delete(Computer::getTable(), ['id' => $item->fields['items_id']]);

        $tab = $this->getTab(1);
        $this->assertStringContainsString('kept', $tab);
        $this->assertStringNotContainsString('deleted', $tab);
    }

    public function testAvailableHardwareIsSortedInCategories(): void
    {
        $this->setConfig('custom_categories', '1');
        $this->selectPeriod('+1 hour', '+2 hours');
        $first = $this->createReservableComputer('zz first');
        $second = $this->createReservableComputer('aa second');
        $this->createReservableComputer('uncategorized');
        $reserved = $this->createReservableComputer('reserved');
        $this->createReservation($reserved, '+1 hour', '+2 hours');
        $this->setCategories('Laptops');
        $this->setCategoryItems('Laptops', [$first, $second, $reserved]);

        $tab = $this->getTab(2);
        $this->assertMatchesRegularExpression('/Laptops.*zz first.*aa second.*uncategorized/s', $tab);
        $this->assertStringNotContainsString('reserved<', $tab);
    }

    public function testCategoryCanBeNamedZero(): void
    {
        $this->setConfig('custom_categories', '1');
        $this->selectPeriod('+1 hour', '+2 hours');
        $id = $this->createReservableComputer('pc');
        $this->setCategories('0');
        $this->setCategoryItems('0', [$id]);

        $this->assertMatchesRegularExpression('#</i>0\s*</h3>#', $this->getTab(2));
    }

    public function testAvailableHardwareCanBeSelected(): void
    {
        $this->selectPeriod('+1 hour', '+2 hours');
        $id = $this->createReservableComputer('<b>pc</b>');

        $tab = $this->getTab(2);
        // read by front/reservation.form.php of GLPI
        $this->assertStringContainsString('name="item[' . $id . ']" value="' . $id . '"', $tab);
        $this->assertStringContainsString('name="begin" value="' . $this->date('+1 hour') . '"', $tab);
        $this->assertStringContainsString('name="end" value="' . $this->date('+2 hours') . '"', $tab);
        $this->assertStringContainsString('front/reservation.php?reservationitems_id=' . $id . '"', $tab);
        $this->assertStringNotContainsString('<b>pc</b>', $tab);
    }

    public function testNoAvailableHardware(): void
    {
        global $DB;

        $DB->update(ReservationItem::getTable(), ['is_active' => 0], ['is_active' => 1]);
        $this->selectPeriod('+1 hour', '+2 hours');

        $tab = $this->getTab(2);
        $this->assertStringContainsString('No hardware available for this period', $tab);
        $this->assertStringNotContainsString('<form', $tab);
    }

    public function testTooltipShowsTheChosenFields(): void
    {
        foreach (['tooltip', 'comment', 'location', 'serial', 'inventory', 'group', 'man_model', 'status'] as $option) {
            $this->setConfig($option, '1');
        }
        $id = $this->createReservableComputer('pc', [
            'serial' => 'SERIAL1',
            'otherserial' => 'INVENTORY1',
            'comment' => 'some comment',
            'computermodels_id' => $this->createItem('ComputerModel', ['name' => 'Model 1'])->getID(),
            'manufacturers_id' => $this->createItem('Manufacturer', ['name' => 'Maker 1'])->getID(),
            'locations_id' => $this->createItem('Location', ['name' => 'Room 1', 'entities_id' => 0, 'is_recursive' => 1])->getID(),
            'states_id' => $this->createItem('State', ['name' => 'State 1', 'entities_id' => 0, 'is_recursive' => 1])->getID(),
        ]);
        $reservation = $this->createReservation($id, '+1 hour', '+2 hours');

        $tooltip = getToolTipforItem(PluginReservationReservation::getReservedItem($reservation));
        $this->assertNotNull($tooltip);
        $this->assertSame('some comment', $tooltip['comment']);
        $this->assertSame(
            ['Room 1', 'INVENTORY1', 'SERIAL1', 'Maker 1 | Model 1', 'State 1'],
            array_column($tooltip['fields'], 'value'),
        );
    }

    public function testDayPeriodFollowsThePlanning(): void
    {
        global $CFG_GLPI;

        $CFG_GLPI['planning_begin'] = '08:30:00';
        $CFG_GLPI['planning_end'] = '18:00:00';
        $this->assertSame(
            ['begin' => '2026-02-28 08:30:00', 'end' => '2026-02-28 18:00:00'],
            PluginReservationMenu::getDayPeriod((int) strtotime('2026-02-28 23:15:00')),
        );
    }
}
