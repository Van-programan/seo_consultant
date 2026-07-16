#!/usr/bin/env php
<?php

require_once __DIR__ . '/../vendor/autoload.php';

use App\Services\MonitoringService;
use App\Capsule\Database;

Database::init();

try {
    $monitoring = new MonitoringService();
    $results = $monitoring->refreshAll();

    foreach ($results as $result) {
        if (isset($result['error'])) {
            echo "Ошибка: " . $result['error'] . "\n";
        } else {
            $name = $result['monitored']->name ?? 'Без названия';
            $position = $result['position'] ?? '?';
        }
    }
} catch (\Exception $e) {
    exit(1);
}
