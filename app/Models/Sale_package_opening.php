<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Sealed packages opened into loose stock to cover the bulk lines of a sale.
 */
class Sale_package_opening extends Model
{
    protected $table = 'sales_package_openings';
    protected $primaryKey = 'sale_id';
    protected $useAutoIncrement = false;
    protected $useSoftDeletes = false;
    protected $returnType = 'array';
    protected $allowedFields = [
        'sale_id',
        'item_id',
        'package_id',
        'location_id',
        'quantity',
        'content_qty',
    ];

    /**
     * @param array<int, array{item_id: int, package_id: int, location_id: int, quantity: float, content_qty: float}> $openings
     */
    public function saveForSale(int $saleId, array $openings): bool
    {
        foreach ($openings as $opening) {
            $saved = $this->db->table($this->table)->insert([
                'sale_id'     => $saleId,
                'item_id'     => (int) $opening['item_id'],
                'package_id'  => (int) $opening['package_id'],
                'location_id' => (int) $opening['location_id'],
                'quantity'    => $opening['quantity'],
                'content_qty' => $opening['content_qty'],
            ]);

            if (!$saved) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<int, array> rows with the package and item names
     */
    public function getBySale(int $saleId): array
    {
        return $this->builder()
            ->select('sales_package_openings.*, item_packages.name AS package_name, items.name AS item_name, items.base_unit')
            ->join('item_packages', 'item_packages.package_id = sales_package_openings.package_id')
            ->join('items', 'items.item_id = sales_package_openings.item_id')
            ->where('sales_package_openings.sale_id', $saleId)
            ->get()
            ->getResultArray();
    }

    public function deleteBySale(int $saleId): bool
    {
        return $this->db->table($this->table)->where('sale_id', $saleId)->delete() !== false;
    }
}
