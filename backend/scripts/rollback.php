#!/usr/bin/env php
<?php
#php scripts/rollback.php

require_once __DIR__ . '/../vendor/autoload.php';

use App\Capsule\Database;
use Illuminate\Database\Capsule\Manager as Capsule;

Database::init();

echo "Откат таблиц...\n";

$schema = Capsule::schema();

if ($schema->hasTable('product_position_histories')) {
    $schema->drop('product_position_histories');
    echo "Таблица product_position_histories удалена\n";
} else {
    echo "Таблица product_position_histories не существует\n";
}

if ($schema->hasTable('monitored_products')) {
    $schema->drop('monitored_products');
    echo "Таблица monitored_products удалена\n";
} else {
    echo "Таблица monitored_products не существует\n";
}

echo "Откат завершен!\n";
