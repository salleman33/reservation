<?php

namespace GlpiPlugin\Reservation\Tests;

use Computer;
use Glpi\DBAL\QueryExpression;
use Glpi\Tests\DbTestCase;
use PluginReservationCategory;
use PluginReservationCategory_Item;
use PluginReservationConfig;
use Reservation;
use ReservationItem;

/**
 * Each test runs in a transaction, which DbTestCase cancels at the end
 */
abstract class ReservationTestCase extends DbTestCase
{
    /** Dates of a test are all relative to its start, so that they don't depend on its duration */
    private int $now;

    public function setUp(): void
    {
        global $DB;

        parent::setUp();
        $this->now = time();
        $this->login();

        // do not depend on what the test database contains
        foreach (
            [
                'glpi_reservations',
                'glpi_plugin_reservation_reservations',
                'glpi_plugin_reservation_categories_items',
                'glpi_plugin_reservation_categories',
                'glpi_plugin_reservation_filterdefaults',
                'glpi_plugin_reservation_configs',
            ] as $table
        ) {
            $DB->delete($table, [new QueryExpression('true')]);
        }
    }

    /**
     * Create a computer that can be reserved
     *
     * @param array<string, mixed> $input fields of the computer
     *
     * @return int id of the reservation item
     */
    protected function createReservableComputer(string $name, array $input = []): int
    {
        $entities_id = getItemByTypeName('Entity', '_test_root_entity', true);
        $computer = $this->createItem(Computer::class, $input + [
            'name' => $name,
            'entities_id' => $entities_id,
        ]);
        return $this->createItem(ReservationItem::class, [
            'itemtype' => Computer::class,
            'items_id' => $computer->getID(),
            'entities_id' => $entities_id,
            'is_active' => 1,
        ])->getID();
    }

    /**
     * @param string $begin any date known by strtotime(), such as "+1 hour"
     * @param string $end any date known by strtotime()
     */
    protected function createReservation(int $reservationitems_id, string $begin, string $end, ?int $users_id = null): Reservation
    {
        return $this->createItem(Reservation::class, [
            'reservationitems_id' => $reservationitems_id,
            'begin' => $this->date($begin),
            'end' => $this->date($end),
            'users_id' => $users_id ?? getItemByTypeName('User', TU_USER, true),
            'comment' => '',
        ], ['begin']); // the automatic check-in changes the begin date
    }

    protected function date(string $date): string
    {
        return date('Y-m-d H:i:s', (int) strtotime($date, $this->now));
    }

    protected function setConfig(string $name, string $value): void
    {
        (new PluginReservationConfig())->setConfigurationValue($name, $value);
    }

    /**
     * Create the categories, as the configuration page does
     *
     * @param string ...$names all the categories: the other ones are deleted
     */
    protected function setCategories(string ...$names): void
    {
        $input = [];
        foreach ($names as $name) {
            $input['category_' . $name] = $name;
        }
        (new PluginReservationCategory())->applyCategoriesConfig($input);
    }

    /**
     * Save the items of a category, as the configuration page does
     *
     * @param int[] $selected
     * @param int[] $removed
     */
    protected function setCategoryItems(string $category, array $selected, array $removed = []): void
    {
        (new PluginReservationCategory())->applyCategoryItem([
            'configCategoryItems' => $category,
            'categoryItems' => json_encode(['selected' => $selected, 'removed' => $removed]),
        ]);
    }

    /**
     * @return int[] ids of the items of a category, sorted by priority
     */
    protected function getCategoryItems(string $category): array
    {
        $item = new PluginReservationCategory();
        $this->assertTrue($item->getFromDBByCrit(['name' => $category]));
        $rows = (new PluginReservationCategory_Item())->find(['categories_id' => $item->getID()], ['priority']);
        return array_map('intval', array_column($rows, 'reservationitems_id'));
    }

    /**
     * Get the data that the plugin adds to a reservation
     *
     * @return array<string, mixed>|null
     */
    protected function getPluginData(Reservation $reservation): ?array
    {
        global $DB;

        $rows = iterator_to_array($DB->request([
            'FROM' => 'glpi_plugin_reservation_reservations',
            'WHERE' => ['reservations_id' => $reservation->getID()],
        ]), false);
        $this->assertLessThanOrEqual(1, count($rows));
        return $rows[0] ?? null;
    }
}
