<?php

require __DIR__ . '/../../../tests/bootstrap.php';

if (!Plugin::isPluginActive('reservation')) {
    throw new RuntimeException('Plugin reservation is not active in the test database, see README.md');
}

require_once __DIR__ . '/ReservationTestCase.php';
