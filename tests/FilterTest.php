<?php

namespace GlpiPlugin\Reservation\Tests;

use Location;
use PHPUnit\Framework\Attributes\DataProvider;
use PluginReservationFilter;
use PluginReservationReservation;

final class FilterTest extends ReservationTestCase
{
    /**
     * @return iterable<string, array{mixed, int[]}>
     */
    public static function idsProvider(): iterable
    {
        yield 'not an array' => ['12', []];
        yield 'numeric strings' => [['1', 2], [1, 2]];
        yield 'duplicates' => [['3', 3, 1], [3, 1]];
        yield 'invalid values' => [['0', '-1', 'abc', '1 OR 1=1', null, ['5'], '7'], [7]];
    }

    /**
     * @param int[] $expected
     */
    #[DataProvider('idsProvider')]
    public function testNormalizeIds(mixed $values, array $expected): void
    {
        $this->assertSame($expected, PluginReservationFilter::normalizeIds($values));
    }

    public function testDefaultsAreUsedUntilTheFormIsSubmitted(): void
    {
        $enabled = ['locations_id' => true, 'groups_id' => true, 'states_id' => false];
        $defaults = ['locations_id' => [1], 'groups_id' => [2], 'states_id' => [3]];

        $this->assertSame(
            ['locations_id' => [1], 'groups_id' => [2], 'states_id' => []],
            PluginReservationFilter::resolveSelections($enabled, null, $defaults),
        );
        // the user has emptied the groups
        $this->assertSame(
            ['locations_id' => [4], 'groups_id' => [], 'states_id' => []],
            PluginReservationFilter::resolveSelections($enabled, ['locations_id' => ['4'], 'states_id' => ['5']], $defaults),
        );
    }

    public function testDefaultIdsAreSaved(): void
    {
        $location = $this->createItem(Location::class, ['name' => 'Room 1', 'entities_id' => 0, 'is_recursive' => 1]);

        // unknown ids are ignored
        PluginReservationFilter::saveDefaultIds('locations_id', [$location->getID(), 99999999]);
        $this->assertSame([$location->getID()], PluginReservationFilter::getDefaultIds('locations_id'));

        PluginReservationFilter::saveDefaultIds('locations_id', []);
        $this->assertSame([], PluginReservationFilter::getDefaultIds('locations_id'));
    }

    public function testLocationFilterIncludesSubLocations(): void
    {
        $building = $this->createItem(Location::class, ['name' => 'Building', 'entities_id' => 0, 'is_recursive' => 1]);
        $room = $this->createItem(Location::class, [
            'name' => 'Room',
            'entities_id' => 0,
            'is_recursive' => 1,
            'locations_id' => $building->getID(),
        ]);
        $in_room = $this->createReservableComputer('in the room', ['locations_id' => $room->getID()]);
        $elsewhere = $this->createReservableComputer('elsewhere');

        $filters = ['locations_id' => [$building->getID()]];
        $get_ids = fn() => array_column(
            PluginReservationReservation::getAvailablesItems($this->date('+1 day'), $this->date('+2 days'), $filters),
            'id',
        );

        $this->assertContains($in_room, $get_ids());
        $this->assertNotContains($elsewhere, $get_ids());

        $this->setConfig('filter_locations_unset', 'include');
        $this->assertContains($elsewhere, $get_ids());
    }
}
