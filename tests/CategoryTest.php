<?php

namespace GlpiPlugin\Reservation\Tests;

use PluginReservationCategory;
use PluginReservationCategory_Item;

final class CategoryTest extends ReservationTestCase
{
    public function testCategoriesAreCreatedAndDeleted(): void
    {
        $this->setCategories('Laptops', 'Cameras');
        $this->assertSame(['Cameras', 'Laptops'], PluginReservationCategory::getCategoriesNames());

        $this->setCategories('Laptops');
        $this->assertSame(['Laptops'], PluginReservationCategory::getCategoriesNames());
    }

    public function testDeletedCategoryReleasesItsItems(): void
    {
        $item = $this->createReservableComputer('pc');
        $this->setCategories('Laptops');
        $this->setCategoryItems('Laptops', [$item]);

        $this->setCategories();
        $this->assertCount(0, (new PluginReservationCategory_Item())->find(['reservationitems_id' => $item]));
    }

    public function testItemsKeepTheChosenOrder(): void
    {
        $first = $this->createReservableComputer('a');
        $second = $this->createReservableComputer('b');
        $this->setCategories('Laptops');

        $this->setCategoryItems('Laptops', [$second, $first]);
        $this->assertSame([$second, $first], $this->getCategoryItems('Laptops'));

        $this->setCategoryItems('Laptops', [$first, $second]);
        $this->assertSame([$first, $second], $this->getCategoryItems('Laptops'));

        $items = array_filter(
            PluginReservationCategory::getReservationItems(),
            fn($item) => $item['category_name'] === 'Laptops',
        );
        $this->assertSame(
            [$first, $second],
            array_column(PluginReservationCategory::sortItemsByPriority(array_reverse($items)), 'id'),
        );
    }

    public function testOnlyRemovedItemsLeaveTheCategory(): void
    {
        $removed = $this->createReservableComputer('a');
        $not_sent = $this->createReservableComputer('b');
        $this->setCategories('Laptops');
        $this->setCategoryItems('Laptops', [$removed, $not_sent]);

        $this->setCategoryItems('Laptops', [], [$removed]);
        $this->assertSame([$not_sent], $this->getCategoryItems('Laptops'));
    }

    public function testItemOfAnotherCategoryIsNotMoved(): void
    {
        $item = $this->createReservableComputer('pc');
        $this->setCategories('Laptops', 'Cameras');
        $this->setCategoryItems('Laptops', [$item]);

        $this->setCategoryItems('Cameras', [$item]);
        $this->assertSame([$item], $this->getCategoryItems('Laptops'));
        $this->assertSame([], $this->getCategoryItems('Cameras'));
        $this->hasSessionMessages(WARNING, [
            'Some items have been assigned to another category in the meantime, they have not been moved',
        ]);
    }

    public function testIncompleteFormIsRefused(): void
    {
        $item = $this->createReservableComputer('pc');
        $this->setCategories('Laptops');
        $this->setCategoryItems('Laptops', [$item]);

        (new PluginReservationCategory())->applyCategoryItem([
            'configCategoryItems' => 'Laptops',
            'categoryItems' => '{"selected": [',
        ]);
        $this->assertSame([$item], $this->getCategoryItems('Laptops'));
        $this->hasSessionMessages(ERROR, ['The form has not been received completely, nothing has been saved']);
    }

    public function testDataOfAReservationItem(): void
    {
        $item = $this->createReservableComputer('pc');
        $this->assertNull(PluginReservationCategory_Item::getCategoryId($item));

        $this->setCategories('Laptops');
        $this->setCategoryItems('Laptops', [$item]);
        $category = new PluginReservationCategory();
        $this->assertTrue($category->getFromDBByCrit(['name' => 'Laptops']));

        $this->assertSame($category->getID(), PluginReservationCategory_Item::getCategoryId($item));
        $this->assertSame([['id' => $item]], PluginReservationCategory_Item::getReservationItemsForCategory('Laptops'));
        $this->assertSame('Computer', PluginReservationCategory_Item::getItemTypeFromId($item));
        $this->assertSame('pc', PluginReservationCategory_Item::getItemNameFromId($item));
    }
}
