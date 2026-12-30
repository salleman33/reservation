<?php

namespace GlpiPlugin\Reservation\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PluginReservationMultiEdit;
use Reservation;
use ReservationItem;
use Session;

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
        // the Enter key uses the first button of the form: it must not delete the reservations
        $update = strpos($form, 'name="update"');
        $purge = strpos($form, 'name="purge"');
        $this->assertNotFalse($update);
        $this->assertNotFalse($purge);
        $this->assertLessThan($purge, $update);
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

    public function testDifferentCommentsAreKeptUnlessReplaced(): void
    {
        $ids = $this->createReservations();
        $this->assertStringNotContainsString('replace_comments', (string) $this->showForm(...$ids));

        $comments = array_combine($ids, ['first comment', '']);
        foreach ($comments as $id => $comment) {
            $reservation = new Reservation();
            $this->assertTrue($reservation->getFromDB($id));
            $this->assertTrue($reservation->update(['id' => $id, 'comment' => $comment]));
        }
        $this->assertStringContainsString('name="replace_comments" value="0"', (string) $this->showForm(...$ids));

        $input = ['resa_ids' => $ids, 'begin' => $this->date('+3 days'), 'end' => $this->date('+4 days'), 'comment' => 'new'];
        $getSaved = fn(string $field): array => array_map(
            fn(int $id): mixed => Reservation::getById($id)->fields[$field] ?? null,
            array_combine($ids, $ids),
        );

        $this->assertTrue((new PluginReservationMultiEdit())->updateMultipleItems($input + ['replace_comments' => '0']));
        $this->assertSame($comments, $getSaved('comment'));
        $this->assertSame(array_fill_keys($ids, $input['begin']), $getSaved('begin'));

        $this->assertTrue((new PluginReservationMultiEdit())->updateMultipleItems($input + ['replace_comments' => '1']));
        $this->assertSame(array_fill_keys($ids, 'new'), $getSaved('comment'));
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

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function limitedRightsProvider(): iterable
    {
        yield 'make a reservation' => ['post-only', ReservationItem::RESERVEANITEM];
        yield 'read and make a reservation' => ['normal', READ | ReservationItem::RESERVEANITEM];
    }

    /**
     * A single reservation of someone else is enough to refuse the whole request
     */
    #[DataProvider('limitedRightsProvider')]
    public function testReservationsOfOthersAreNotPurged(string $login, int $rights): void
    {
        $user = getItemByTypeName('User', $login, true);
        $own = $this->createReservation($this->createReservableComputer('own'), '+1 day', '+2 days', $user)->getID();
        $others = $this->createReservations();

        $this->login($login);
        Session::changeActiveEntities('all');
        $_SESSION['glpiactiveprofile'][Reservation::$rightname] = $rights;

        $multiedit = new PluginReservationMultiEdit();
        $this->assertFalse($multiedit->purgeMultipleItems(['resa_ids' => $others]));
        $this->assertFalse($multiedit->purgeMultipleItems(['resa_ids' => [$own, $others[0]]]));
        $this->assertCount(3, (new Reservation())->find(['id' => [$own, ...$others]]));
    }

    #[DataProvider('limitedRightsProvider')]
    public function testReservationsOfOthersAreNotUpdated(string $login, int $rights): void
    {
        $others = $this->createReservations();

        $this->login($login);
        Session::changeActiveEntities('all');
        $_SESSION['glpiactiveprofile'][Reservation::$rightname] = $rights;

        $this->assertFalse((new PluginReservationMultiEdit())->updateMultipleItems([
            'resa_ids' => $others,
            'begin' => $this->date('+3 days'),
            'end' => $this->date('+4 days'),
            'comment' => 'changed',
        ]));
        $this->assertCount(0, (new Reservation())->find(['id' => $others, 'comment' => 'changed']));
    }

    public function testUserPurgesTheirOwnReservations(): void
    {
        $user = getItemByTypeName('User', 'post-only', true);
        $ids = array_map(
            fn(string $name): int => $this->createReservation($this->createReservableComputer($name), '+1 day', '+2 days', $user)->getID(),
            ['a', 'b'],
        );

        $this->login('post-only');
        $_SESSION['glpiactiveprofile'][Reservation::$rightname] = ReservationItem::RESERVEANITEM;

        $this->assertTrue((new PluginReservationMultiEdit())->purgeMultipleItems(['resa_ids' => $ids]));
        $this->assertCount(0, (new Reservation())->find(['id' => $ids]));
    }

    public function testAdministratorPurgesTheReservationsOfOthers(): void
    {
        $user = getItemByTypeName('User', 'post-only', true);
        $ids = array_map(
            fn(string $name): int => $this->createReservation($this->createReservableComputer($name), '+1 day', '+2 days', $user)->getID(),
            ['a', 'b'],
        );

        $this->assertTrue((new PluginReservationMultiEdit())->purgeMultipleItems(['resa_ids' => $ids]));
        $this->assertCount(0, (new Reservation())->find(['id' => $ids]));
    }
}
