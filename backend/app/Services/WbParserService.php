<?php

namespace App\Services;

class WbParserService
{
    private string $deviceId;
    private string $userAgent;
    private string $spaVersion;
    private string $regionId;
    private string $wbToken;
    private string $wbauid;
    private int $delayMin;
    private int $delayMax;
    private string $lastError;

    public function __construct()
    {
        $this->deviceId = 'site_' . bin2hex(random_bytes(16));
        $this->spaVersion = '14.16.1';
        $this->regionId = '-1257786';
        $this->wbauid = time() . random_int(100000000, 999999999);
        $this->wbauid = time() . random_int(100000000, 999999999);
        $this->wbToken = '';

        $this->delayMin = 5;
        $this->delayMax = 7;
    }

    public function setCookies(string $cookies): void
    {
        $cookiePairs = explode('; ', $cookies);

        foreach ($cookiePairs as $pair) {
            if (strpos($pair, 'x_wbaas_token=') === 0) {
                $this->wbToken = str_replace('x_wbaas_token=', '', $pair);
            }
        }
    }

    public function setUserAgent(string $userAgent): void
    {
        $this->userAgent = $userAgent;
    }

    public function getOwnProduct(int $article): array
    {
        return $this->getProductsByArticles([$article]);
    }

    public function getProductsByArticles(array $articles): array
    {

        if (empty($articles)) {
            return [
                'data' => [],
                'error' => 'empty',
                'message' => 'Артикулы не переданы'
            ];
        }

        if (count($articles) === 1) {
            $articles[] = 0;
        }

        $nm = implode(';', $articles);
        $url = "https://www.wildberries.ru/__internal/u-card/cards/v4/detail";
        $params = [
            'appType' => '1',
            'curr' => 'rub',
            'dest' => $this->regionId,
            'spp' => '30',
            'hide_vflags' => '4294967296',
            'hide_dtype' => '15',
            'mtype' => '257',
            'lang' => 'ru',
            'ab_testing' => 'false',
            'nm' => $nm
        ];
        $url .= '?' . http_build_query($params);

        $headers = [
            'accept: */*',
            'accept-language: ru-RU,ru;q=0.9,en-US;q=0.8,en;q=0.7',
            'deviceid: ' . $this->deviceId,
            'priority: u=1, i',
            'referer: https://www.wildberries.ru/catalog/' . ($articles[0] ?? 0) . '/detail.aspx',
            'sec-ch-ua: "Google Chrome";v="149", "Chromium";v="149", "Not)A;Brand";v="24"',
            'sec-ch-ua-mobile: ?0',
            'sec-ch-ua-platform: "Windows"',
            'sec-fetch-dest: empty',
            'sec-fetch-mode: cors',
            'sec-fetch-site: same-origin',
            'user-agent: ' . $this->userAgent,
            'x-requested-with: XMLHttpRequest',
            'x-spa-version: ' . $this->spaVersion,
        ];

        $cookies = $this->getCookies();

        $response = $this->makeRequest($url, $headers, $cookies, true, true);

        if (!$response) {
            if ($this->lastError === 'antibot') {
                return [
                    'data' => [],
                    'error' => 'antibot',
                    'message' => 'Wildberries заблокировал запрос. Попробуйте позже или обновите страницу.'
                ];
            }
            return [
                'data' => [],
                'error' => 'no_response',
                'message' => 'Нет ответа от сервера Wildberries'
            ];
        }

        if (strpos($response, 'антибот') !== false || strpos($response, 'captcha') !== false) {
            $this->lastError = 'antibot';
            return [
                'data' => [],
                'error' => 'antibot',
                'message' => 'Wildberries заблокировал запрос. Попробуйте позже или обновите страницу.'
            ];
        }

        $data = json_decode($response, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return [
                'data' => [],
                'error' => 'json_error',
                'message' => 'Ошибка парсинга ответа от Wildberries'
            ];
        }

        if (empty($data['products'])) {
            return [
                'data' => [],
                'error' => 'not_found',
                'message' => 'Товар с артикулом ' . ($articles[0] ?? '') . ' не найден на Wildberries. Проверьте правильность артикула.'
            ];
        }

        $products = [];
        foreach ($data['products'] as $product) {
            if (($product['id'] ?? 0) == 0) continue;

            $extra = $this->getProductExtra($product['id'] ?? 0);
            $products[] = $this->formatProductData($product, $extra);
        }

        return [
            'data' => $products,
            'error' => null,
            'message' => null,
        ];
    }

    public function getReviews(int $article): array
    {
        $reviews = [];
        $url = "https://feedback-view-03.wb.ru/feedbacks/tags/v1/{$article}?lang=ru";

        $headers = [
            'accept: application/json',
            'accept-language: ru-RU,ru;q=0.9,en-US;q=0.8,en;q=0.7',
            'user-agent: ' . $this->userAgent,
        ];

        $response = $this->makeRequest($url, $headers, '', false);
        if (!$response) return [];

        $data = json_decode($response, true);
        if (empty($data['summary'])) return [];

        $advantages = [];
        $disadvantages = [];
        foreach ($data['summary'] as $tag) {
            if ($tag['plus_count'] > 0) {
                $advantages[] = "{$tag['name']}: {$tag['plus_count']}";
            }
            if ($tag['minus_count'] > 0) {
                $disadvantages[] = "{$tag['name']}: {$tag['minus_count']}";
            }
        }

        $reviews[] = [
            'rating' => null,
            'text' => "Статистика отзывов",
            'advantages' => implode('; ', $advantages),
            'disadvantages' => implode('; ', $disadvantages),
            'date' => date('Y-m-d'),
            'author' => 'Статистика WB',
        ];

        return $reviews;
    }

    public function getCompetitors(string $query, int $ownArticle): array
    {
        $searchResults = $this->searchProducts($query);

        if (empty($searchResults)) {
            return [
                'data' => [],
                'error' => null,
                'message' => null
            ];
        }

        $competitorArticles = [];
        $competitorPositions = [];
        $counter = 0;
        $position = 1;

        foreach ($searchResults as $item) {
            if (isset($item['promoted']) && $item['promoted'] === true) {
                $position++;
                continue;
            }

            if ($item['id'] == $ownArticle) {
                $position++;
                continue;
            }

            $competitorArticles[] = $item['id'];
            $competitorPositions[$item['id']] = $position;
            $counter++;
            $position++;

            if ($counter >= 2) break;
        }

        if (empty($competitorArticles)) {
            return [
                'data' => [],
                'error' => null,
                'message' => null
            ];
        }

        $result = $this->getProductsByArticles($competitorArticles);
        $competitors = $result['data'] ?? [];

        foreach ($competitors as &$competitor) {
            $id = (int)$competitor['productId'];
            $competitor['position'] = $competitorPositions[$id] ?? null;
        }

        return [
            'data' => $competitors,
            'error' => null,
            'message' => null
        ];
    }

    public function getProductPosition(string $query, int $ownArticle): ?int
    {
        $page = 1;
        $limit = 100;
        $maxPages = 10;

        while ($page <= $maxPages) {
            $searchResults = $this->searchProducts($query, $page, $limit);

            if (empty($searchResults)) {
                break;
            }

            $position = 1;
            foreach ($searchResults as $item) {
                $globalPosition = ($page - 1) * $limit + $position;

                if ($item['id'] == $ownArticle) {
                    return $globalPosition;
                }
                $position++;
            }

            $page++;
        }

        return null;
    }

    private function searchProducts(string $query, int $page = 1, int $limit = 100): array
    {
        $url = 'https://www.wildberries.ru/__internal/u-search/exactmatch/ru/common/v18/search';
        $params = [
            'ab_testing' => 'false',
            'appType' => '1',
            'curr' => 'rub',
            'dest' => $this->regionId,
            'hide_dtype' => '15',
            'hide_vflags' => '4294967296',
            'inheritFilters' => 'undefined',
            'lang' => 'ru',
            'locale' => 'ru',
            'query' => $query,
            'resultset' => 'catalog',
            'sort' => 'popular',
            'spp' => '30',
            'suppressSpellcheck' => 'false',
            'page' => $page,
            'limit' => $limit,
        ];
        $url .= '?' . http_build_query($params);

        $headers = [
            'accept: */*',
            'accept-language: ru-RU,ru;q=0.9,en-US;q=0.8,en;q=0.7',
            'deviceid: ' . $this->deviceId,
            'priority: u=1, i',
            'referer: https://www.wildberries.ru/catalog/0/search.aspx?search=' . urlencode($query),
            'sec-ch-ua: "Google Chrome";v="149", "Chromium";v="149", "Not)A;Brand";v="24"',
            'sec-ch-ua-mobile: ?0',
            'sec-ch-ua-platform: "Windows"',
            'sec-fetch-dest: empty',
            'sec-fetch-mode: cors',
            'sec-fetch-site: same-origin',
            'user-agent: ' . $this->userAgent,
            'x-queryid: qid' . time() . random_int(100000000, 999999999),
            'x-requested-with: XMLHttpRequest',
            'x-spa-version: ' . $this->spaVersion,
            'x-userid: 0'
        ];

        $cookies = $this->getCookies();
        $response = $this->makeRequest($url, $headers, $cookies);

        if (!$response) {
            return [];
        }

        $data = json_decode($response, true);

        if (!empty($data['products'])) {
            return $data['products'];
        }

        if (!empty($data['data']['products'])) {
            return $data['data']['products'];
        }

        return [];
    }

    private function getProductExtra(int $article): array
    {
        $vol = floor($article / 100000);
        $part = floor($article / 1000);

        $url = "https://sam-basket-cdn-01.geobasket.ru/vol{$vol}/part{$part}/{$article}/info/ru/card.json";

        $headers = [
            'accept: application/json',
            'accept-language: ru-RU,ru;q=0.9,en-US;q=0.8,en;q=0.7',
            'user-agent: ' . $this->userAgent,
        ];

        $response = $this->makeRequest($url, $headers, '', false);

        if (!$response) {
            return ['description' => null, 'attributes' => []];
        }

        $data = json_decode($response, true);

        if (empty($data)) {
            return ['description' => null, 'attributes' => []];
        }

        $description = $data['description'] ?? null;
        $attributes = [];

        if (!empty($data['grouped_options'])) {
            foreach ($data['grouped_options'] as $group) {
                if (!empty($group['options'])) {
                    foreach ($group['options'] as $option) {
                        $name = $option['name'] ?? '';
                        $value = $option['value'] ?? '';
                        if (!empty($name) && !empty($value)) {
                            $attributes[$name] = $value;
                        }
                    }
                }
            }
        }

        if (empty($attributes) && !empty($data['options'])) {
            foreach ($data['options'] as $option) {
                $name = $option['name'] ?? '';
                $value = $option['value'] ?? '';
                if (!empty($name) && !empty($value)) {
                    $attributes[$name] = $value;
                }
            }
        }

        return [
            'description' => $description,
            'attributes' => $attributes
        ];
    }

    private function getCookies(): string
    {
        return "_wbauid={$this->wbauid}; x_wbaas_token={$this->wbToken}";
    }

    private function formatProductData(array $product, array $extra): array
    {
        $article = $product['id'] ?? 0;

        $price = 0;
        if (!empty($product['sizes']) && !empty($product['sizes'][0]['price']['product'])) {
            $price = $product['sizes'][0]['price']['product'] / 100;
        }

        $rating = $product['reviewRating'] ?? $product['rating'] ?? 0;
        $reviews = $product['feedbacks'] ?? 0;

        $images = $this->getImages($product);
        $image = $images[0] ?? '';

        return [
            'productId' => (string)$article,
            'name' => $product['name'] ?? 'Без названия',
            'description' => $extra['description'] ?? '',
            'attributes' => $extra['attributes'] ?? [],
            'image' => $image,
            'price' => $price,
            'rating' => $rating,
            'reviews' => $reviews,
            'position' => null
        ];
    }

    private function getImages(array $product): array
    {
        $images = [];
        $article = $product['id'] ?? 0;

        if ($article > 0) {
            $vol = floor($article / 100000);
            $part = floor($article / 1000);
            $images[] = "https://sam-basket-cdn-01.geobasket.ru/vol{$vol}/part{$part}/{$article}/images/big/1.webp";
        }

        return $images;
    }

    private function makeRequest(string $url, array $headers = [], string $cookies = '', bool $isWb = true, bool $isFirst = false): ?string
    {
        if (!$isFirst) {
            $this->randomDelay();
        }

        $filteredHeaders = [];
        foreach ($headers as $header) {
            if (strpos($header, 'sec-ch-ua') !== false) {
                continue;
            }
            if (strpos($header, 'sec-fetch') !== false) {
                continue;
            }
            if (strpos($header, 'priority') !== false) {
                continue;
            }
            $filteredHeaders[] = $header;
        }

        $headerArgs = '';
        foreach ($filteredHeaders as $header) {
            $headerArgs .= ' -H "' . $header . '"';
        }

        $cookieArg = $cookies ? ' --cookie "' . addslashes($cookies) . '"' : '';

        if (!$isWb) {
            $cmd = "curl -L \"{$url}\"{$headerArgs}{$cookieArg} -s";
            $response = shell_exec($cmd);
            return $response;
        }

        $cmd = "curl_chrome116 -L \"{$url}\"{$headerArgs}{$cookieArg} -s";
        $dockerCmd = "docker exec curl_impersonate {$cmd}";

        $response = shell_exec($dockerCmd);

        if ($response === null || $response === false || empty($response)) {
            return null;
        }

        if (strpos($response, '<!DOCTYPE html>') !== false || strpos($response, 'антибот') !== false) {
            $this->lastError = 'antibot';
            return null;
        }

        return $response;
    }

    private function randomDelay(): void
    {
        $delay = rand($this->delayMin, $this->delayMax);
        sleep($delay);
    }
}
