<?php

namespace GlpiPlugin\Reservation\Tests;

use PluginReservationMultiEdit;
use Reservation;

final class MultiEditTest extends ReservationTestCase
{
    /**
     * @return int[] ids of two reservations on the same period
     */
    private function createReservations(): array
    {
        return array_map(
            fn(string $name): int => $this->createReservation($this->createReservableComputer($name), '+1 day', '+2 days')->getID(),
            ['a', 'b'],
        );
    }

    private function showForm(int ...$ids): string|false
    {
        ob_start();
        $shown = (new PluginReservationMultiEdit())->showFormForReservations($ids);
        $form = (string) ob_get_clean();
        return $shown ? $form : false;
    }

    public function testFormShowsTheReservations(): void
    {
        $ids = $this->createReservations();
        $form = (string) $this->showForm(...$ids);
        foreach ($ids as $id) {
            $this->assertStringContainsString("name=\"resa_ids[$id]\"", $form);
        }
    }

    public function testReservationsMustHaveTheSamePeriod(): void
    {
        [$first] = $this->createReservations();
        $other = $this->createReservation($this->createReservableComputer('c'), '+1 day', '+3 days')->getID();

        $this->assertFalse($this->showForm($first, $other));
        $this->assertFalse($this->showForm($first));
    }

    public function testDatesOfAllTheReservationsAreUpdated(): void
    {
        $ids = $this->createReservations();
        $input = ['begin' => $this->date('+3 days'), 'end' => $this->date('+4 days'), 'comment' => "l'été"];

        $this->assertTrue((new PluginReservationMultiEdit())->updateMultipleItems($input + ['resa_ids' => $ids]));

        foreach ($ids as $id) {
            $reservation = new Reservation();
            $this->assertTrue($reservation->getFromDB($id));
            $this->assertSame($input, array_intersect_key($reservation->fields, $input));
        }
    }

    /**
     * The end is before the begin: nothing is saved
     */
    public function testInvalidDatesAreRefused(): void
    {
        $ids = $this->createReservations();
        $input = ['begin' => $this->date('+4 days'), 'end' => $this->date('+3 days'), 'comment' => ''];

        $this->assertFalse((new PluginReservationMultiEdit())->updateMultipleItems($input + ['resa_ids' => $ids]));

        $reservation = new Reservation();
        $this->assertTrue($reservation->getFromDB($ids[0]));
        $this->assertSame($this->date('+1 day'), $reservation->fields['begin']);
        $this->hasSessionMessages(ERROR, ['Error in entering dates. The starting date is later than the ending date']);
    }

    public function testReservationsArePurged(): void
    {
        $ids = $this->createReservations();
        $this->assertTrue((new PluginReservationMultiEdit())->purgeMultipleItems(['resa_ids' => $ids]));
        $this->assertCount(0, (new Reservation())->find(['id' => $ids]));
    }
}
