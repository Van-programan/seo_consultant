<?php

namespace App\Services;

use App\DTO\ProductDTO;

class RecommendationService
{
    private LocalModelService $localModel;

    public function __construct(LocalModelService $localModel)
    {
        $this->localModel = $localModel;
    }

    public function generate(ProductDTO $own, array $competitors, string $query, array $reviews): string
    {
        $prompt = $this->buildPrompt($own, $competitors, $query, $reviews);
        return $this->localModel->generate($prompt);
    }

    private function buildPrompt(ProductDTO $own, array $competitors, string $query, array $reviews): string
    {
        $ownName = $this->cleanText($own->name ?? 'Без названия');
        $ownDescription = $this->cleanText(substr($own->description ?? '', 0, 300));
        $ownReviews = $own->reviews ?? 0;
        $ownPosition = $own->position ?? '?';
        $ownImage = $this->cleanText($own->image ?? 'нет фото');

        $competitorsData = [];
        $competitorsText = '';

        if (!empty($competitors)) {
            $competitorsText = "КОНКУРЕНТЫ:\n";
            $topCompetitors = array_slice($competitors, 0, 3);

            foreach ($topCompetitors as $i => $comp) {
                if (!$comp instanceof ProductDTO) continue;

                $compName = $this->cleanText($comp->name ?? 'Без названия');
                $compDescription = $this->cleanText(substr($comp->description ?? '', 0, 200));
                $compReviews = $comp->reviews ?? 0;
                $compPosition = $comp->position ?? '?';
                $compImage = $this->cleanText($comp->image ?? 'нет фото');

                $competitorsData[] = [
                    'name' => $compName,
                    'reviews' => $compReviews,
                    'position' => $compPosition,
                ];

                $competitorsText .= sprintf(
                    "Артикул %d:\n" .
                        "  Название: %s\n" .
                        "  Отзывов: %s\n" .
                        "  Позиция: %s\n" .
                        "  Описание: %s\n" .
                        "  Фото: %s\n\n",
                    $i + 1,
                    $compName,
                    $compReviews,
                    $compPosition,
                    $compDescription,
                    $compImage
                );
            }
        }

        $neededReviews = $this->analyzeReviews($ownReviews, $ownPosition, $competitorsData);
        $reviewText = $this->formatReviewsForPrompt($reviews);

        $prompt = "Ты — SEO-эксперт по маркетплейсам. 
    
            Данные о товаре:
            - Название: {$ownName}
            - Описание: {$ownDescription}
            - Отзывов: {$ownReviews}
            - Позиция: {$ownPosition}
            - Фото: {$ownImage}
            - Запрос пользователя: {$query}

            {$competitorsText}

            Анализ отзывов:
            Чтобы подняться на позицию выше, нужно накрутить {$neededReviews} отзывов.

            Жалобы пользователей:
            {$reviewText}

            === ЗАДАНИЕ ===
            Напиши рекомендации по улучшению карточки товара. ИСПОЛЬЗУЙ ТОЛЬКО ДАННЫЕ ВЫШЕ.

            1. НАЗВАНИЕ: [напиши, какие ключевые слова добавить в название на основе конкурентов]
            2. ОПИСАНИЕ: [напиши, что добавить в описание, чтобы перекрыть конкурентов]
            3. ФОТО: [напиши, какие фото добавить, основываясь на конкурентах]
            4. ОТЗЫВЫ: Скопируй тупо предложение с анализа отзывов
            5. ИТОГ: [возьми основные жалобы пользователей и напиши, как их исправить]

            ПИШИ КОРОТКО. ТОЛЬКО ПО ДЕЛУ. НЕ ПРИДУМЫВАЙ ТОГО, ЧЕГО НЕТ В ДАННЫХ.
            ";

        return $prompt;
    }

    private function formatReviewsForPrompt(array $reviews): string
    {
        $text = '';
        foreach (array_slice($reviews, 0, 10) as $i => $review) {
            if (!empty($review['text'])) {
                $text .= sprintf(
                    "%d. %s\n",
                    $i + 1,
                    $this->cleanText(substr($review['text'], 0, 300))
                );
            }

            if (!empty($review['disadvantages'])) {
                $text .= "  {$review['disadvantages']}\n";
            }

            if ($review['rating'] !== null && $review['rating'] <= 3) {
                $text .= "  Рейтинг: {$review['rating']} (плохой)\n";
            }
        }
        return $text;
    }


    private function analyzeReviews(int $ownReviews, $ownPosition, array $competitors): string
    {
        if (empty($competitors)) {
            return "Нет конкурентов для анализа.\n";
        }

        usort($competitors, function ($a, $b) {
            return ($a['position']) - ($b['position']);
        });

        $allData = array_merge(
            [['reviews' => $ownReviews, 'position' => $ownPosition]],
            $competitors
        );

        $regression = $this->calculateLinearRegression($allData);

        $targetPosition = max(1, $ownPosition - 2);
        $predictedReviews = $this->predictReviewsForPosition($targetPosition, $regression);

        $competitorReviews = array_column($competitors, 'reviews');
        $avgCompetitorReviews = count($competitorReviews) > 0
            ? round(array_sum($competitorReviews) / count($competitorReviews))
            : 0;

        $neededReviews = max(
            $predictedReviews,
            $avgCompetitorReviews,
            $ownReviews + 10
        );

        $neededReviews = round($neededReviews / 10) * 10;

        return $neededReviews - $ownReviews;
    }


    private function calculateLinearRegression(array $data): array
    {
        $n = count($data);
        if ($n < 2) return ['a' => 0, 'b' => 0];

        $sumX = 0;
        $sumY = 0;
        $sumXY = 0;
        $sumX2 = 0;

        foreach ($data as $item) {
            $x = (float)$item['reviews'];
            $y = (float)$item['position'];
            $sumX += $x;
            $sumY += $y;
            $sumXY += $x * $y;
            $sumX2 += $x * $x;
        }

        $b = ($n * $sumXY - $sumX * $sumY) / ($n * $sumX2 - $sumX * $sumX);
        $a = ($sumY - $b * $sumX) / $n;

        return [
            'a' => round($a, 4),
            'b' => round($b, 6),
        ];
    }

    private function predictReviewsForPosition(int $targetPosition, array $regression): int
    {
        $b = $regression['b'];
        $a = $regression['a'];

        if ($b == 0) {
            return 0;
        }

        $predicted = ($targetPosition - $a) / $b;
        $predicted = max(0, $predicted);

        return (int)round($predicted);
    }

    private function cleanText(?string $text): string
    {
        if ($text === null) {
            return '';
        }

        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        $text = preg_replace('/[^\P{C}\n\r\t]/u', '', $text);
        $text = preg_replace('/\s+/', ' ', $text);

        return trim($text);
    }
}
