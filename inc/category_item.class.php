<?php

include_once(__DIR__ . '/includes.php');

class PluginReservationCategory_Item extends CommonDBChild
{
    /**
     * @param int $nb for singular or plural
     **/
    public static function getTypeName($nb = 0)
    {
        return _n('CategoryItem', 'CategoriesItems', $nb, 'reservation');
    }

    /**
     * @return list<array{id: int}> items for a category
     */
    public static function getReservationItemsForCategory(string $name = ''): array
    {
        global $DB;

        $category = new PluginReservationCategory();
        if (!$category->getFromDBByCrit(['name' => $name])) {
            return [];
        }

        $table = self::getTable();
        $iterator = $DB->request([
            'SELECT' => 'glpi_reservationitems.id',
            'FROM' => 'glpi_reservationitems',
            'INNER JOIN' => [
                $table => [
                    'ON' => [
                        'glpi_reservationitems' => 'id',
                        $table => 'reservationitems_id',
                    ],
                ],
            ],
            'WHERE' => ["$table.categories_id" => $category->getID()],
        ]);

        $res = [];
        foreach ($iterator as $row) {
            $res[] = ['id' => PluginReservationValue::toInt(PluginReservationValue::toArray($row)['id'] ?? 0)];
        }
        return $res;
    }

    /**
     * Get the category id of a reservationitem
     * @param int $item_id the reservationitem id
     * @return int|null the category id, null if the item has no category
     */
    public static function getCategoryId(int $item_id): ?int
    {
        $category_item = new self();
        if (!$category_item->getFromDBByCrit(['reservationitems_id' => $item_id])) {
            return null;
        }
        return PluginReservationValue::toInt($category_item->fields['categories_id']);
    }

    /**
     * Get the itemtype of the reservationitem
     * @param int $id the reservationitem id
     */
    public static function getItemTypeFromId(int $id): string
    {
        $item = new ReservationItem();
        return $item->getFromDB($id) ? PluginReservationValue::toString($item->fields['itemtype']) : '';
    }

    /**
     * Get the items_id of the reservationitem
     * @param int $id the reservationitem id
     * @return int|null null if the reservationitem does not exist
     */
    public static function getItemIdFromId(int $id): ?int
    {
        $item = new ReservationItem();
        return $item->getFromDB($id) ? PluginReservationValue::toInt($item->fields['items_id']) : null;
    }

    /**
     * Get the name of the reservationitem
     * @param int $id the reservationitem id
     * @return string name of the reservation item
     */
    public static function getItemNameFromId(int $id): string
    {
        $item = getItemForItemtype(self::getItemTypeFromId($id));
        if (!($item instanceof CommonDBTM) || !$item->getFromDB(self::getItemIdFromId($id) ?? 0)) {
            return '';
        }
        return PluginReservationValue::toString($item->fields['name'] ?? '');
    }

    /**
     * Get the comment of the reservationitem
     * @param int $id the reservationitem id
     */
    public static function getItemCommentFromId(int $id): string
    {
        $item = new ReservationItem();
        return $item->getFromDB($id) ? PluginReservationValue::toString($item->fields['comment']) : '';
    }
}
