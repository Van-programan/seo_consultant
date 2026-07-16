<?php

require_once __DIR__ . '/../vendor/autoload.php';

use App\Capsule\Database;
use App\Controllers\MonitoringController;
use App\Controllers\ParserController;

Database::init();

$parseController = new ParserController();
$monitorController = new MonitoringController();

$method = $_SERVER['REQUEST_METHOD'];
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($method === 'POST') {
    if ($uri === '/api/parser/ozon') {
        $parseController->parseOzon();
        return;
    }

    if ($uri === '/api/parser/wb') {
        $parseController->parseWb();
        return;
    }

    if ($uri === '/api/monitoring/refresh') {
        $monitorController->refreshAll();
        return;
    }

    if (preg_match('/^\/api\/monitoring\/refresh\/(\d+)$/', $uri, $matches)) {
        $monitorController->refreshOne((int)$matches[1]);
        return;
    }

    if ($uri === '/api/monitoring/start') {
        $monitorController->startMonitoring();
        return;
    }
}


if ($method === 'GET' && $uri === '/api/monitoring/history') {
    $monitorController->getHistory();
    return;
}

if ($method === 'DELETE' && preg_match('/^\/api\/monitoring\/stop\/(\d+)$/', $uri, $matches)) {
    $monitorController->stopMonitoring((int)$matches[1]);
    return;
}


header('Content-Type: application/json');
http_response_code(404);
echo json_encode(['error' => 'Маршрут не найден']);
