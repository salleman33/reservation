<?php

namespace GlpiPlugin\Reservation\Tests;

use CronTask;
use PluginReservationReservation;
use PluginReservationTask;
use Reservation;

final class TaskTest extends ReservationTestCase
{
    private function getTask(string $name): CronTask
    {
        $task = new CronTask();
        $this->assertTrue($task->getFromDBbyName(PluginReservationTask::class, $name));
        return $task;
    }

    public function testTasksAreRegistered(): void
    {
        $this->getTask('checkReservations');
        $this->getTask('sendMailLateReservations');
    }

    public function testExpiredReservationIsExtended(): void
    {
        $this->setConfig('extension_time', '2');
        $reservation = $this->createReservation($this->createReservableComputer('pc'), '-3 hours', '-5 minutes');

        $this->assertSame(1, PluginReservationTask::checkExpiration($this->getTask('checkReservations')));

        $this->assertTrue($reservation->getFromDB($reservation->getID()));
        $this->assertGreaterThan($this->date('+110 minutes'), $reservation->fields['end']);
    }

    public function testReturnedReservationIsNotExtended(): void
    {
        $reservation = $this->createReservation($this->createReservableComputer('pc'), '-3 hours', '-5 minutes');
        PluginReservationReservation::checkoutReservation($reservation->getID());

        $this->assertSame(0, PluginReservationTask::checkExpiration($this->getTask('checkReservations')));
    }

    public function testConflictDeletesTheNextReservation(): void
    {
        $this->setConfig('extension_time', '2');
        $this->setConfig('conflict_action', 'delete');
        $item = $this->createReservableComputer('pc');
        $this->createReservation($item, '-3 hours', '-5 minutes');
        $next = $this->createReservation($item, '+1 hour', '+4 hours', getItemByTypeName('User', 'tech', true));

        PluginReservationTask::checkExpiration($this->getTask('checkReservations'));

        $this->assertFalse((new Reservation())->getFromDB($next->getID()));
    }

    public function testConflictDelaysTheNextReservation(): void
    {
        $this->setConfig('extension_time', '2');
        $this->setConfig('conflict_action', 'delay');
        $item = $this->createReservableComputer('pc');
        $late = $this->createReservation($item, '-3 hours', '-5 minutes');
        $next = $this->createReservation($item, '+1 hour', '+4 hours', getItemByTypeName('User', 'tech', true));

        PluginReservationTask::checkExpiration($this->getTask('checkReservations'));

        $this->assertTrue($late->getFromDB($late->getID()));
        $this->assertTrue($next->getFromDB($next->getID()));
        $this->assertSame($late->fields['end'], $next->fields['begin']);
    }

    public function testMissedCheckinDeletesTheReservation(): void
    {
        $this->setConfig('checkin', '1');
        $this->setConfig('checkin_timeout', '1');
        $this->setConfig('checkin_action', '2');
        $missed = $this->createReservation($this->createReservableComputer('a'), '-2 hours', '+2 hours');
        $recent = $this->createReservation($this->createReservableComputer('b'), '-10 minutes', '+2 hours');

        $this->assertSame(1, PluginReservationTask::checkGone($this->getTask('checkReservations')));

        $this->assertFalse((new Reservation())->getFromDB($missed->getID()));
        $this->assertTrue((new Reservation())->getFromDB($recent->getID()));
    }
}
