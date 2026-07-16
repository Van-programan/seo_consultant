<?php

namespace App\Services;

use App\Models\MonitoredProduct;
use App\Models\ProductPositionHistory;

class MonitoringService
{
    private OzonParserService $ozonParser;
    private WbParserService $wbParser;

    public function __construct()
    {
        $this->ozonParser = new OzonParserService();
        $this->wbParser = new WbParserService();
    }

    public function startMonitoring(
        string $productId,
        string $name,
        string $marketplace,
        string $searchQuery,
        string $productUrl,
        int $position
    ): MonitoredProduct {
        $now = date('Y-m-d H:i:s');

        $monitored = MonitoredProduct::updateOrCreate(
            ['product_id' => $productId],
            [
                'name' => $name,
                'marketplace' => $marketplace,
                'search_query' => $searchQuery,
                'product_url' => $productUrl,
                'current_position' => $position,
                'last_check_at' => $now,
            ]
        );

        ProductPositionHistory::create([
            'monitored_product_id' => $monitored->id,
            'position' => $position,
            'checked_at' => $now,
        ]);

        return $monitored;
    }

    public function refreshAll(): array
    {
        $results = [];
        $monitored = MonitoredProduct::all();

        foreach ($monitored as $item) {
            $results[] = $this->refreshOne($item);
        }

        return $results;
    }

    public function refreshOne(MonitoredProduct $monitored): array
    {
        $article = (int)$monitored->product_id;
        $query = $monitored->search_query;
        $marketplace = $monitored->marketplace;

        $parser = $marketplace === 'wb' ? $this->wbParser : $this->ozonParser;
        $position = $parser->getProductPosition($query, $article);

        if ($position === null) {
            return [
                'error' => 'Товар не найден в поиске',
                'monitored' => $monitored,
            ];
        }

        $now = date('Y-m-d H:i:s');

        $monitored->update([
            'current_position' => $position,
            'last_check_at' => $now,
        ]);

        ProductPositionHistory::create([
            'monitored_product_id' => $monitored->id,
            'position' => $position,
            'checked_at' => $now,
        ]);

        return [
            'monitored' => $monitored,
            'position' => $position,
        ];
    }

    public function stopMonitoring(int $id): array
    {
        $monitored = MonitoredProduct::find($id);

        if (!$monitored) {
            return [
                'success' => false,
                'error' => 'Мониторинг не найден',
            ];
        }

        ProductPositionHistory::where('monitored_product_id', $id)->delete();
        $monitored->delete();

        return [
            'success' => true,
            'message' => 'Мониторинг отменен',
            'id' => $id,
        ];
    }

    public function getHistory(): array
    {
        $monitored = MonitoredProduct::with('history')->get();

        return $monitored->map(function ($item) {
            return [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'name' => $item->name,
                'marketplace' => $item->marketplace,
                'search_query' => $item->search_query,
                'product_url' => $item->product_url,
                'current_position' => $item->current_position,
                'last_check_at' => $item->last_check_at?->toISOString(),
                'history' => $item->history->map(function ($h) {
                    return [
                        'position' => $h->position,
                        'checked_at' => $h->checked_at?->toISOString(),
                    ];
                }),
            ];
        })->toArray();
    }
}
