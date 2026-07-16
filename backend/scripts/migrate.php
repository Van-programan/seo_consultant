#!/usr/bin/env php
<?php
# php scripts/migrate.php

require_once __DIR__ . '/../vendor/autoload.php';

use App\Capsule\Database;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Capsule\Manager as Capsule;

Database::init();

echo "Создание таблиц...\n";

$schema = Capsule::schema();

if (!$schema->hasTable('monitored_products')) {
    $schema->create('monitored_products', function (Blueprint $table) {
        $table->id();
        $table->string('product_id')->unique();
        $table->string('name');
        $table->string('marketplace');
        $table->string('search_query');
        $table->string('product_url');
        $table->integer('current_position')->nullable();
        $table->timestamp('last_check_at')->nullable();
        $table->timestamps();
    });
    echo "Таблица monitored_products создана\n";
} else {
    echo "Таблица monitored_products уже существует\n";
}

if (!$schema->hasTable('product_position_histories')) {
    $schema->create('product_position_histories', function (Blueprint $table) {
        $table->id();
        $table->foreignId('monitored_product_id')->constrained('monitored_products')->onDelete('cascade');
        $table->integer('position');
        $table->timestamp('checked_at');
        $table->timestamps();
    });
    echo "Таблица product_position_histories создана\n";
} else {
    echo "Таблица product_position_histories уже существует\n";
}

echo "Готово!\n";
