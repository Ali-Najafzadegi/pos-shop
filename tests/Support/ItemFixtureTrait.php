<?php

namespace Tests\Support;

use App\Models\Item;
use App\Models\Item_package;
use App\Models\Item_package_quantity;
use Config\Database;

trait ItemFixtureTrait
{
    protected function createTestItem(int $stockType = HAS_STOCK): int
    {
        $itemData = [
            'item_id'               => null,
            'name'                  => 'Test Item',
            'description'           => 'Test Item',
            'category'              => 'Test Category',
            'cost_price'            => 1.00,
            'unit_price'            => 5.00,
            'reorder_level'         => 0,
            'item_number'           => 'TEST-' . uniqid(),
            'allow_alt_description' => 0,
            'is_serialized'         => 0,
            'stock_type'            => $stockType,
            'deleted'               => 0,
        ];

        $itemModel = model(Item::class);
        $itemModel->save_value($itemData);

        return (int) $itemData['item_id'];
    }

    /**
     * Adds a sealed package size to an item and stocks it in one location.
     */
    protected function createTestPackage(int $itemId, float $content, float $sealed, int $locationId, ?float $price = 10.00): int
    {
        $model = model(Item_package::class);
        $model->insert([
            'item_id'     => $itemId,
            'name'        => 'Pack ' . $content,
            'kind'        => PACKAGE_KIND_PACK,
            'content_qty' => $content,
            'barcode'     => null,
            'unit_price'  => $price,
            'cost_price'  => 1.00,
            'sort'        => 0,
            'deleted'     => 0,
        ]);
        $packageId = (int) $model->getInsertID();

        model(Item_package_quantity::class)->setQuantity($packageId, $locationId, $sealed);

        return $packageId;
    }

    protected function getPackageQuantity(int $packageId, int $locationId): float
    {
        return model(Item_package_quantity::class)->getQuantity($packageId, $locationId);
    }

    protected function getItemQuantity(int $itemId, int $locationId): float
    {
        $row = Database::connect()->table('item_quantities')
            ->where('item_id', $itemId)
            ->where('location_id', $locationId)
            ->get()
            ->getRow();

        return $row === null ? 0.0 : (float) $row->quantity;
    }
}
