<?php

namespace GlpiPlugin\Reservation\Tests;

use CronTask;
use PluginReservationConfig;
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

    /**
     * Both reservations end before the next run: the second one is merged into the first one, then must be skipped
     */
    public function testNextReservationOfTheSameUserIsMerged(): void
    {
        $this->setConfig('extension_time', '2');
        $item = $this->createReservableComputer('pc');
        $late = $this->createReservation($item, '-3 hours', '-5 minutes');
        $next = $this->createReservation($item, '+10 minutes', '+1 hour');

        PluginReservationTask::checkExpiration($this->getTask('checkReservations'));

        $this->assertFalse((new Reservation())->getFromDB($next->getID()));
        $this->assertTrue($late->getFromDB($late->getID()));
        $this->assertSame($next->fields['end'], $late->fields['end']);
        $this->assertSame(' ((extension : 1))', $late->fields['comment']);
        $this->assertSame($next->fields['end'], $this->getPluginData($late)['baselinedate'] ?? null);
    }

    public function testCronTasksRun(): void
    {
        $this->assertSame(0, PluginReservationTask::cronCheckReservations($this->getTask('checkReservations')));
        $this->assertSame(0, PluginReservationTask::cronSendMailLateReservations($this->getTask('sendMailLateReservations')));
    }

    public function testAutomaticMailIsEnabledByTheConfiguration(): void
    {
        foreach ([CronTask::STATE_WAITING, CronTask::STATE_DISABLE] as $state) {
            (new PluginReservationConfig())->setMailAutomaticAction($state);
            $this->assertSame($state, $this->getTask('sendMailLateReservations')->fields['state']);
        }
    }

    public function testMailModeAndAutomaticActionStayInSync(): void
    {
        $config = new PluginReservationConfig();
        foreach (['0', '1'] as $mode) {
            $config->setMailMode($mode);
            foreach ([$mode, ['1'], ['0'], [], null, '', '2', 'abc'] as $value) {
                $config->setMailMode($value);
                $this->assertSame($mode, PluginReservationConfig::getConfigurationValue('mode_auto'));
                $this->assertSame((int) $mode, $this->getTask('sendMailLateReservations')->fields['state']);
            }
        }
    }
}
