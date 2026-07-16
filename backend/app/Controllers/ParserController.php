<?php

namespace App\Controllers;

use App\DTO\ProductDTO;
use App\Services\OzonParserService;
use App\Services\WbParserService;
use App\Services\RecommendationService;
use App\Services\LocalModelService;

class ParserController
{
    private OzonParserService $ozonParser;
    private WbParserService $wbParser;
    private RecommendationService $recommendationService;

    public function __construct()
    {
        $this->ozonParser = new OzonParserService();
        $this->wbParser = new WbParserService();
        $this->recommendationService = new RecommendationService(new LocalModelService());
    }

    public function parseOzon(): void
    {
        $this->handleStream('ozon');
    }

    public function parseWb(): void
    {
        $this->handleStream('wb');
    }

    private function handleStream(string $marketplace): void
    {
        header('Content-Type: text/event-stream');
        header('Cache-Control: no-cache');
        header('X-Accel-Buffering: no');
        header('Content-Encoding: none');

        $input = json_decode(file_get_contents('php://input'), true);

        if (!$input || !isset($input['article']) || !isset($input['query'])) {
            $this->sendEvent('error', 'Необходимо передать article и query');
            return;
        }

        $article = (int)$input['article'];
        $query = (string)$input['query'];

        $cookies = $input['cookies'] ?? null;
        $userAgent = $input['userAgent'] ?? null;

        $this->sendEvent('status', 'Собираем данные о товаре...');

        $parser = $marketplace === 'wb' ? $this->wbParser : $this->ozonParser;

        if ($cookies) {
            if ($marketplace === 'wb') {
                $parser->setCookies($cookies);
            } else {
                $parser->setSessionCookie($cookies);
            }
        }
        if ($userAgent) {
            $parser->setUserAgent($userAgent);
        }

        $result = $parser->getOwnProduct($article);

        if ($result === null || empty($result)) {
            $this->sendEvent('error', 'Не удалось получить данные от сервера Wildberries');
            return;
        }

        if (isset($result['error']) && $result['error'] !== null) {
            $errorMessage = $result['message'] ?? 'Неизвестная ошибка';
            $this->sendEvent('error', $errorMessage);
            return;
        }

        $ownProductData = $result['data'] ?? null;

        if (empty($ownProductData)) {
            $errorMessage = 'Товар не найден на ' . ($marketplace === 'wb' ? 'Wildberries' : 'Ozon') . '. Проверьте правильность артикула.';
            $this->sendEvent('error', $errorMessage);
            return;
        }

        if (is_array($ownProductData) && isset($ownProductData[0])) {
            $ownProductData = $ownProductData[0];
        }

        if (empty($ownProductData) || !isset($ownProductData['productId'])) {
            $this->sendEvent('error', 'Не удалось получить данные о товаре. Возможно, артикул указан неверно.');
            return;
        }

        $this->sendEvent('status', 'Парсим отзывы товара...');

        $reviews = [];
        if ($marketplace === 'wb') {
            $reviews = $this->wbParser->getReviews($article);
        } else {
            $reviews = $this->ozonParser->getReviews($article, 5);
        }

        $this->sendEvent('status', 'Ищем и парсим конкурентов...');

        $position = $parser->getProductPosition($query, $article);
        $ownProductData['position'] = $position;

        $competitorsData = $parser->getCompetitors($query, $article);
        $competitorsList = $competitorsData['data'] ?? [];

        try {
            $ownProduct = ProductDTO::fromArray($ownProductData);

            $competitors = [];
            foreach ($competitorsList as $i => $compData) {
                $competitors[] = ProductDTO::fromArray($compData);
            }
        } catch (\Exception $e) {
            $this->sendEvent('error', 'Ошибка преобразования данных: ' . $e->getMessage());
            return;
        }

        $this->sendEvent('status', 'Генерируем SEO-рекомендации...');

        $recommendations = '';
        try {
            $recommendations = $this->recommendationService->generate($ownProduct, $competitors, $query, $reviews);
        } catch (\Exception $e) {
            $recommendations = "Не удалось сгенерировать рекомендации: " . $e->getMessage();
        }

        $this->sendEvent('status', 'Готово!');

        $this->sendEvent('result', [
            'ownProduct' => $ownProduct->toArray(),
            'competitors' => array_map(fn(ProductDTO $dto) => $dto->toArray(), $competitors),
            'recommendations' => $recommendations,
        ]);

        $this->sendEvent('close', '');
    }

    private function sendEvent(string $event, $data): void
    {
        $jsonData = json_encode($data, JSON_UNESCAPED_UNICODE);
        echo "event: {$event}\n";
        echo "data: {$jsonData}\n\n";
        ob_flush();
        flush();
    }
}
