<?php

namespace App\Controllers;

use App\Services\MonitoringService;
use App\Models\MonitoredProduct;

class MonitoringController
{
    private MonitoringService $monitoringService;

    public function __construct()
    {
        $this->monitoringService = new MonitoringService();
    }

    public function startMonitoring(): void
    {
        $input = json_decode(file_get_contents('php://input'), true);

        if (!$input || !isset($input['productId']) || !isset($input['marketplace'])) {
            $this->sendJsonResponse(['error' => 'Необходимо передать productId и marketplace'], 400);
            return;
        }

        $position = (int)($input['position'] ?? 0);

        $monitored = $this->monitoringService->startMonitoring(
            (string)$input['productId'],
            (string)($input['name'] ?? ''),
            (string)$input['marketplace'],
            (string)($input['searchQuery'] ?? ''),
            (string)($input['productUrl'] ?? ''),
            $position
        );

        $this->sendJsonResponse([
            'success' => true,
            'monitored' => $monitored->toArray(),
        ]);
    }

    public function getHistory(): void
    {
        $history = $this->monitoringService->getHistory();

        $this->sendJsonResponse([
            'success' => true,
            'data' => $history,
        ]);
    }

    public function refreshAll(): void
    {
        $results = $this->monitoringService->refreshAll();

        $this->sendJsonResponse([
            'success' => true,
            'data' => $results,
        ]);
    }

    public function refreshOne(int $id): void
    {
        $monitored = MonitoredProduct::find($id);

        if (!$monitored) {
            $this->sendJsonResponse(['error' => 'Мониторинг не найден'], 404);
            return;
        }

        $result = $this->monitoringService->refreshOne($monitored);

        $this->sendJsonResponse([
            'success' => true,
            'data' => $result,
        ]);
    }

    public function stopMonitoring(int $id): void
    {
        $result = $this->monitoringService->stopMonitoring($id);

        if (!$result['success']) {
            $this->sendJsonResponse(['error' => $result['error']], 404);
            return;
        }

        $this->sendJsonResponse([
            'success' => true,
            'message' => $result['message'],
            'id' => $result['id'],
        ]);
    }

    private function sendJsonResponse(array $data, int $statusCode = 200): void
    {
        header('Content-Type: application/json');
        http_response_code($statusCode);
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
}
