<?php

namespace GlpiPlugin\Reservation\Tests;

use PluginReservationConfig;

final class ConfigTest extends ReservationTestCase
{
    public function testDefaultValue(): void
    {
        $this->assertSame('fallback', PluginReservationConfig::getConfigurationValue('unknown_option', 'fallback'));
    }

    public function testValueIsCreatedThenReplaced(): void
    {
        $this->setConfig('test_option', 'first');
        $this->assertSame('first', PluginReservationConfig::getConfigurationValue('test_option'));

        $this->setConfig('test_option', '0');
        $this->assertSame('0', PluginReservationConfig::getConfigurationValue('test_option', 1));
    }

    public function testSpecialCharactersAreKept(): void
    {
        $value = "l'été \"\\ 100%";
        $this->setConfig('test_option', 'first');
        $this->setConfig('test_option', $value);
        $this->assertSame($value, PluginReservationConfig::getConfigurationValue('test_option'));
    }
}
