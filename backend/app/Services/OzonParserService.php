<?php

namespace App\Services;

class OzonParserService
{
    private string $userAgent;
    private int $delayMin;
    private int $delayMax;
    private string $sessionCookie;
    private string $baseUrl = 'https://www.ozon.ru/api/entrypoint-api.bx/page/json/v2';

    public function __construct()
    {
        $this->sessionCookie = '';
        $this->delayMin = 3;
        $this->delayMax = 5;
    }

    public function setSessionCookie(string $cookies): void
    {
        $this->sessionCookie = $cookies;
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

        $products = [];
        foreach ($articles as $article) {
            $result = $this->getProductByArticle($article);

            if ($result['error'] === 'antibot') {
                return $result;
            }

            if ($result['data']) {
                $products[] = $result['data'];
            }
            $this->randomDelay();
        }

        return [
            'data' => $products,
            'error' => null,
            'message' => null,
        ];
    }

    private function getProductByArticle(int $article): array
    {
        $priceResult = $this->fetchProductData($article, '');
        $mainResult = $this->fetchProductData($article, 'pdpPage2column');
        $reviewsResult = $this->fetchProductData($article, 'pdpReviews');

        if ($priceResult['error'] === 'antibot' || $mainResult['error'] === 'antibot' || $reviewsResult['error'] === 'antibot') {
            return [
                'data' => null,
                'error' => 'antibot',
                'message' => 'Ozon заблокировал запрос. Попробуйте позже или обновите страницу.'
            ];
        }

        $priceData = $priceResult['data'];
        $mainData = $mainResult['data'];
        $reviewsData = $reviewsResult['data'];

        if (!$priceData && !$mainData && !$reviewsData) {
            return [
                'data' => null,
                'error' => 'not_found',
                'message' => 'Товар не найден на Ozon. Проверьте правильность артикула.'
            ];
        }

        return [
            'data' => $this->parseOzonProduct($priceData, $mainData, $reviewsData, $article),
            'error' => null,
            'message' => null,
        ];
    }

    private function fetchProductData(int $article, string $container = ''): array
    {
        if ($container) {
            $url = $this->baseUrl . '?url=' . urlencode("/product/{$article}/?layout_container={$container}&layout_page_index=2");
        } else {
            $url = $this->baseUrl . '?url=' . urlencode("/product/{$article}/");
        }

        $headers = $this->getHeaders($article);
        $response = $this->makeRequest($url, $headers);

        if (!$response) {
            return ['data' => null, 'error' => 'no_response'];
        }

        if (strpos($response, 'антибот') !== false || strpos($response, 'captcha') !== false) {
            return ['data' => null, 'error' => 'antibot'];
        }

        $data = json_decode($response, true);
        if (empty($data)) {
            return ['data' => null, 'error' => 'empty_data'];
        }

        return ['data' => $data, 'error' => null];
    }

    private function getHeaders(int $article): array
    {
        $pageViewId = $this->generatePageViewId();
        $parentRequestId = $this->generateRequestId();

        return [
            'Accept: application/json',
            'Accept-Language: ru-RU,ru;q=0.9,en-US;q=0.8,en;q=0.7',
            'Content-Type: application/json',
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36',
            'Sec-Ch-Ua: "Google Chrome";v="150", "Chromium";v="150", "Not)A;Brand";v="24"',
            'Sec-Ch-Ua-Mobile: ?0',
            'Sec-Ch-Ua-Platform: "Windows"',
            'Sec-Fetch-Dest: empty',
            'Sec-Fetch-Mode: cors',
            'Sec-Fetch-Site: same-origin',
            'Priority: u=1, i',
            'X-O3-App-Name: dweb_client',
            'X-O3-App-Version: release_13-6-2026_03ef3a53',
            'X-O3-Manifest-Version: frontend-ozon-ru:03ef3a53d22a2de1210c936f0694a6ddd23fa17e,sf-render-api:2c029f8e3e480478816dab03f5190e93adecce34,search-render-api:1c659925409d6d30a78d117c7ca49fc408069780,fav-render-api:0f3962c8258e91b5ef9f049d447c7443be6d9253,checkout-render-api:3202d234bfe989861e0940c40abe61a188440311,pdp-render-api:306415909a87f5afe23cdc7129b7039e5fa78da9',
            'X-O3-Parent-Requestid: ' . $parentRequestId,
            'X-Page-Previous: search',
            'X-Page-View-Id: ' . $pageViewId,
            'Referer: https://www.ozon.ru/product/' . $article . '/',
            'Cookie: ' . $this->sessionCookie
        ];
    }

    public function getReviews(int $article, int $limit): array
    {
        $badReviews = [];
        $page = 1;
        $perPage = 10;
        $maxPages = ceil($limit / $perPage);

        while ($page <= $maxPages && count($badReviews) < $limit) {
            $url = $this->baseUrl . '?url=' . urlencode(
                "/product/{$article}/?layout_container=reviewshelfpaginator&layout_page_index={$page}&page={$page}&reviewsVariantMode=2&sort=published_at_desc"
            );

            $headers = $this->getHeaders($article);
            $response = $this->makeRequest($url, $headers);

            if (!$response) break;

            $data = json_decode($response, true);
            if (empty($data['widgetStates'])) break;

            $reviewsData = null;
            foreach ($data['widgetStates'] as $key => $value) {
                if (strpos($key, 'webListReviews') !== false) {
                    $reviewsData = json_decode($value, true);
                    break;
                }
            }

            if (empty($reviewsData) || empty($reviewsData['products'])) break;

            foreach ($reviewsData['products'] as $productId => $productData) {
                if (!empty($productData['reviews'])) {
                    foreach ($productData['reviews'] as $review) {
                        $rating = $review['rating'] ?? 5;

                        if ($rating <= 3) {
                            $badReviews[] = [
                                'rating' => $rating,
                                'text' => $review['text'] ?? '',
                                'advantages' => $review['advantages'] ?? '',
                                'disadvantages' => $review['disadvantages'] ?? '',
                                'date' => $review['date'] ?? '',
                                'author' => $review['author'] ?? '',
                            ];
                            if (count($badReviews) >= $limit) break 3;
                        }
                    }
                }
            }

            $page++;
            $this->randomDelay();
        }

        return $badReviews;
    }

    private function parseOzonProduct(?array $priceData, ?array $mainData, ?array $reviewsData, int $article): array
    {
        $product = [
            'productId' => (string)$article,
            'name' => '',
            'price' => 0,
            'rating' => null,
            'reviews' => 0,
            'image' => '',
            'description' => '',
            'attributes' => [],
            'position' => null
        ];

        if ($priceData) {
            if (!empty($priceData['meta'])) {
                foreach ($priceData['meta'] as $meta) {
                    if (isset($meta['property']) && $meta['property'] === 'og:title' && !empty($meta['content'])) {
                        $product['name'] = trim($meta['content']);
                        break;
                    }
                }
            }

            if (empty($product['name']) && !empty($priceData['seo']['title'])) {
                $product['name'] = $this->truncateTitle($priceData['seo']['title']);
            }

            if (!empty($priceData['seo']['meta'])) {
                foreach ($priceData['seo']['meta'] as $meta) {
                    if (isset($meta['property']) && $meta['property'] === 'og:image' && !empty($meta['content'])) {
                        $product['image'] = $meta['content'];
                        break;
                    }
                }
            }

            if (!empty($priceData['widgetStates'])) {
                foreach ($priceData['widgetStates'] as $widgetKey => $widgetValue) {
                    $widgetData = json_decode($widgetValue, true);
                    if (!is_array($widgetData)) continue;
                    if (
                        strpos($widgetKey, 'Price') !== false ||
                        strpos($widgetKey, 'price') !== false
                    ) {
                        $priceValue = null;

                        if (isset($widgetData['price'])) {
                            $priceValue = $this->cleanPrice($widgetData['price']);
                        } elseif (isset($widgetData['currentPrice'])) {
                            $priceValue = $this->cleanPrice($widgetData['currentPrice']);
                        } elseif (isset($widgetData['price']['price'])) {
                            $priceValue = $this->cleanPrice($widgetData['price']['price']);
                        } elseif (isset($widgetData['price']['amount'])) {
                            $priceValue = $this->cleanPrice($widgetData['price']['amount']);
                        } elseif (isset($widgetData['displayPrice'])) {
                            $priceValue = $this->cleanPrice($widgetData['displayPrice']);
                        } elseif (isset($widgetData['minPrice'])) {
                            $priceValue = $this->cleanPrice($widgetData['minPrice']);
                        }

                        if ($priceValue !== null && $priceValue > 0) {
                            $product['price'] = (float)$priceValue;
                            break;
                        }
                    }
                }
            }
        }

        if ($mainData) {
            if (empty($product['name']) && !empty($mainData['meta'])) {
                foreach ($mainData['meta'] as $meta) {
                    if (isset($meta['property']) && $meta['property'] === 'og:title' && !empty($meta['content'])) {
                        $product['name'] = trim($meta['content']);
                        break;
                    }
                }
            }

            if (empty($product['name']) && !empty($mainData['seo']['title'])) {
                $product['name'] = $this->truncateTitle($mainData['seo']['title']);
            }

            if (empty($product['image']) && !empty($mainData['seo']['meta'])) {
                foreach ($mainData['seo']['meta'] as $meta) {
                    if (isset($meta['property']) && $meta['property'] === 'og:image' && !empty($meta['content'])) {
                        $product['image'] = $meta['content'];
                        break;
                    }
                }
            }

            if (!empty($mainData['widgetStates'])) {
                foreach ($mainData['widgetStates'] as $widgetKey => $widgetValue) {
                    $widgetData = json_decode($widgetValue, true);
                    if (!is_array($widgetData)) continue;

                    if (strpos($widgetKey, 'webDescription') !== false) {
                        if (isset($widgetData['richAnnotation'])) {
                            $product['description'] = $widgetData['richAnnotation'];
                        } elseif (isset($widgetData['richAnnotationJson']['content'])) {
                            $descriptionParts = [];
                            foreach ($widgetData['richAnnotationJson']['content'] as $block) {
                                if (isset($block['text']['items'])) {
                                    foreach ($block['text']['items'] as $item) {
                                        if ($item['type'] === 'text' && !empty($item['content'])) {
                                            $descriptionParts[] = trim($item['content']);
                                        }
                                    }
                                }
                                if (isset($block['text']['content']) && is_string($block['text']['content'])) {
                                    $descriptionParts[] = trim($block['text']['content']);
                                }
                            }
                            $product['description'] = implode(' ', $descriptionParts);
                        } elseif (isset($widgetData['text'])) {
                            $product['description'] = $widgetData['text'];
                        }
                    }

                    if (strpos($widgetKey, 'webCharacteristics') !== false) {
                        if (!empty($widgetData['characteristics'])) {
                            foreach ($widgetData['characteristics'] as $charGroup) {
                                if (!empty($charGroup['short'])) {
                                    foreach ($charGroup['short'] as $char) {
                                        $name = $char['name'] ?? '';
                                        $values = $char['values'] ?? [];
                                        if (!empty($name) && !empty($values)) {
                                            $value = $values[0]['text'] ?? '';
                                            if (!empty($value)) {
                                                $product['attributes'][$name] = $value;
                                            }
                                        }
                                    }
                                }
                                if (!empty($charGroup['long'])) {
                                    foreach ($charGroup['long'] as $char) {
                                        $name = $char['name'] ?? '';
                                        $values = $char['values'] ?? [];
                                        if (!empty($name) && !empty($values)) {
                                            $value = $values[0]['text'] ?? '';
                                            if (!empty($value)) {
                                                $product['attributes'][$name] = $value;
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }

        if ($reviewsData) {
            if (!empty($reviewsData['widgetStates'])) {
                foreach ($reviewsData['widgetStates'] as $widgetKey => $widgetValue) {
                    $widgetData = json_decode($widgetValue, true);
                    if (!is_array($widgetData)) continue;

                    if (strpos($widgetKey, 'webReviewTabs') !== false) {
                        if (!empty($widgetData['tabs'])) {
                            foreach ($widgetData['tabs'] as $tab) {
                                if (isset($tab['value']) && $tab['value'] === 'reviews' && isset($tab['counter'])) {
                                    $product['reviews'] = (int)$tab['counter'];
                                    break;
                                }
                            }
                        }
                    }
                }
            }
        }

        return $product;
    }

    private function cleanPrice($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return (float)$value;
        }

        if (is_string($value)) {
            $cleaned = preg_replace('/[^\d.,]/u', '', $value);
            $cleaned = str_replace(',', '.', $cleaned);

            if (is_numeric($cleaned)) {
                return (float)$cleaned;
            }
        }

        return null;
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

            if (isset($item['id']) && (int)$item['id'] === $ownArticle) {
                $position++;
                continue;
            }

            $competitorArticles[] = (int)$item['id'];
            $competitorPositions[(int)$item['id']] = $position;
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
        $maxPages = 15;

        while ($page <= $maxPages) {
            $searchResults = $this->searchProducts($query, $page, $limit);

            if (empty($searchResults)) {
                break;
            }

            $position = 1;
            foreach ($searchResults as $item) {
                $globalPosition = ($page - 1) * $limit + $position;

                if (isset($item['id']) && (int)$item['id'] === $ownArticle) {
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
        $encodedQuery = urlencode($query);
        $url = $this->baseUrl . '?url=' . urlencode("/search/?text={$encodedQuery}&from_global=true&page={$page}&limit={$limit}");

        $headers = $this->getHeaders(0);
        $response = $this->makeRequest($url, $headers);

        if (!$response) {
            return [];
        }

        $data = json_decode($response, true);

        if (empty($data['widgetStates'])) {
            return [];
        }

        $products = [];
        foreach ($data['widgetStates'] as $widgetKey => $widgetValue) {
            if (strpos($widgetKey, 'tileGridDesktop') !== false) {
                $widgetData = json_decode($widgetValue, true);

                if (!empty($widgetData['sharedData']['products'])) {
                    $products = $widgetData['sharedData']['products'];
                    break;
                }

                if (!empty($widgetData['products'])) {
                    $products = $widgetData['products'];
                    break;
                }

                if (!empty($widgetData['items'])) {
                    $products = $widgetData['items'];
                    break;
                }
            }
        }

        return $products;
    }

    private function generatePageViewId(): string
    {
        return bin2hex(random_bytes(8)) . '-' . bin2hex(random_bytes(4)) . '-4' . bin2hex(random_bytes(3)) . '-' . bin2hex(random_bytes(4)) . '-' . bin2hex(random_bytes(12));
    }

    private function generateRequestId(): string
    {
        return bin2hex(random_bytes(16));
    }

    private function makeRequest(string $url, array $headers = [], $isFirst = false): ?string
    {
        if (!$isFirst) {
            $this->randomDelay();
        }

        $cookieString = '';
        foreach ($headers as $key => $header) {
            if (strpos($header, 'Cookie:') === 0) {
                $cookieString = trim(str_replace('Cookie:', '', $header));
                unset($headers[$key]);
            }
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_USERAGENT, $this->userAgent);

        if (!empty($cookieString)) {
            curl_setopt($ch, CURLOPT_COOKIE, $cookieString);
        }

        if (!empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            return null;
        }

        return $response;
    }

    private function truncateTitle(string $title): string
    {
        $parts = explode(',', $title, 2);
        return trim($parts[0]);
    }

    private function randomDelay(): void
    {
        $delay = rand($this->delayMin, $this->delayMax);
        sleep($delay);
    }
}
