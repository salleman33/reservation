<?php

use function Safe\json_encode;

function logIfDebug(string $message = '', mixed $data = ''): void
{
    if (!empty($_SESSION['glpi_use_mode'])) {
        Toolbox::logInFile('reservations_plugin', $message . " : " . json_encode($data) . "\n");
    }
}
