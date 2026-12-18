<?php

namespace App\Models;

use CodeIgniter\Database\RawSql;
use CodeIgniter\Model;

/**
 * Number of sealed packages per stock location.
 */
class Item_package_quantity extends Model
{
    protected $table = 'item_package_quantities';
    protected $primaryKey = 'package_id';
    protected $useAutoIncrement = false;
    protected $useSoftDeletes = false;
    protected $returnType = 'array';
    protected $allowedFields = [
        'package_id',
        'location_id',
        'quantity',
    ];

    public function getQuantity(int $packageId, int $locationId): float
    {
        $row = $this->builder()
            ->select('quantity')
            ->where('package_id', $packageId)
            ->where('location_id', $locationId)
            ->get()
            ->getRowArray();

        return (float) ($row['quantity'] ?? 0);
    }

    /**
     * @param int[] $packageIds
     * @return array<int, float> package_id => quantity
     */
    public function getQuantities(array $packageIds, int $locationId): array
    {
        $packageIds = array_values(array_unique(array_map('intval', $packageIds)));
        $quantities = array_fill_keys($packageIds, 0.0);

        if (empty($packageIds)) {
            return [];
        }

        $rows = $this->builder()
            ->whereIn('package_id', $packageIds)
            ->where('location_id', $locationId)
            ->get()
            ->getResultArray();

        foreach ($rows as $row) {
            $quantities[(int) $row['package_id']] = (float) $row['quantity'];
        }

        return $quantities;
    }

    /**
     * @param int[] $packageIds
     * @return array<int, array<int, float>> package_id => location_id => quantity
     */
    public function getQuantitiesAllLocations(array $packageIds): array
    {
        $packageIds = array_values(array_unique(array_map('intval', $packageIds)));

        if (empty($packageIds)) {
            return [];
        }

        $quantities = [];
        foreach ($this->builder()->whereIn('package_id', $packageIds)->get()->getResultArray() as $row) {
            $quantities[(int) $row['package_id']][(int) $row['location_id']] = (float) $row['quantity'];
        }

        return $quantities;
    }

    /**
     * Adds $change sealed packages. With $mustStayNonNegative the change is refused
     * (false) when it would leave fewer than zero packages: sealed packages that do
     * not exist cannot be sold or opened.
     */
    public function changeQuantity(int $packageId, int $locationId, float $change, bool $mustStayNonNegative = false): bool
    {
        $exists = $this->builder()
            ->where('package_id', $packageId)
            ->where('location_id', $locationId)
            ->countAllResults() > 0;

        if (!$exists) {
            if ($mustStayNonNegative && $change < 0) {
                return false;
            }

            return $this->db->table($this->table)->insert([
                'package_id'  => $packageId,
                'location_id' => $locationId,
                'quantity'    => $change,
            ]);
        }

        $builder = $this->db->table($this->table)
            ->where('package_id', $packageId)
            ->where('location_id', $locationId);

        if ($mustStayNonNegative) {
            $builder->where('quantity + ' . $this->db->escape($change) . ' >= 0', null, false);
        }

        $builder->set('quantity', new RawSql('quantity + ' . $this->db->escape($change)), false);

        if (!$builder->update()) {
            return false;
        }

        return !$mustStayNonNegative || $this->db->affectedRows() === 1 || $change == 0.0;
    }

    public function setQuantity(int $packageId, int $locationId, float $quantity): bool
    {
        $builder = $this->db->table($this->table);
        $builder->set(['package_id' => $packageId, 'location_id' => $locationId, 'quantity' => $quantity]);
        $builder->updateFields(['quantity']);

        return $builder->upsert() !== false;
    }

    /**
     * Locks the rows of these packages until the current transaction ends.
     *
     * @param int[] $packageIds
     */
    public function lockForUpdate(array $packageIds, int $locationId): void
    {
        $packageIds = array_values(array_unique(array_map('intval', $packageIds)));

        if (empty($packageIds)) {
            return;
        }

        $this->db->query(
            'SELECT package_id FROM ' . $this->db->prefixTable($this->table)
            . ' WHERE location_id = ? AND package_id IN (' . implode(',', $packageIds) . ') FOR UPDATE',
            [$locationId]
        );
    }
}
