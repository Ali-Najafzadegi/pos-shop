<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Sealed package sizes of an item (e.g. 0.5 kg pack, 1 kg pack, 10 kg tin).
 * content_qty is the amount of the item's base unit inside one package.
 */
class Item_package extends Model
{
    protected $table = 'item_packages';
    protected $primaryKey = 'package_id';
    protected $useAutoIncrement = true;
    protected $useSoftDeletes = false;
    protected $returnType = 'array';
    protected $allowedFields = [
        'item_id',
        'name',
        'kind',
        'content_qty',
        'barcode',
        'unit_price',
        'cost_price',
        'sort',
        'deleted',
    ];

    public function getInfo(int $packageId): ?array
    {
        return $this->builder()->where('package_id', $packageId)->get()->getRowArray();
    }

    /**
     * @return array<int, array> package_id => package, smallest content first
     */
    public function getByItem(int $itemId, bool $includeDeleted = false): array
    {
        $builder = $this->builder()->where('item_id', $itemId);

        if (!$includeDeleted) {
            $builder->where('deleted', 0);
        }

        $packages = [];
        foreach ($builder->orderBy('content_qty', 'asc')->orderBy('sort', 'asc')->get()->getResultArray() as $row) {
            $packages[(int) $row['package_id']] = $row;
        }

        return $packages;
    }

    /**
     * @param int[] $itemIds
     * @return array<int, array<int, array>> item_id => package_id => package
     */
    public function getByItems(array $itemIds): array
    {
        $itemIds = array_values(array_unique(array_map('intval', $itemIds)));

        if (empty($itemIds)) {
            return [];
        }

        $rows = $this->builder()
            ->whereIn('item_id', $itemIds)
            ->where('deleted', 0)
            ->orderBy('content_qty', 'asc')
            ->get()
            ->getResultArray();

        $packages = [];
        foreach ($rows as $row) {
            $packages[(int) $row['item_id']][(int) $row['package_id']] = $row;
        }

        return $packages;
    }

    public function findByBarcode(string $barcode): ?array
    {
        $barcode = trim($barcode);

        if ($barcode === '') {
            return null;
        }

        return $this->builder()
            ->select('item_packages.*')
            ->join('items', 'items.item_id = item_packages.item_id')
            ->where('item_packages.barcode', $barcode)
            ->where('item_packages.deleted', 0)
            ->where('items.deleted', 0)
            ->get()
            ->getRowArray();
    }

    public function barcodeTakenByOther(string $barcode, int $itemId): bool
    {
        return $this->builder()
            ->where('barcode', $barcode)
            ->where('deleted', 0)
            ->where('item_id !=', $itemId)
            ->countAllResults() > 0;
    }

    /**
     * Inserts, updates and soft-deletes the packages of an item.
     *
     * @param array<int, array> $rows Each row has package_id (NEW_ENTRY for new), name, kind,
     *                                content_qty, barcode, unit_price, cost_price
     * @return array<int, int>|false row index => package_id
     */
    public function saveForItem(int $itemId, array $rows): array|false
    {
        $existing = $this->getByItem($itemId);
        $kept = [];
        $ids = [];

        foreach (array_values($rows) as $sort => $row) {
            $data = [
                'item_id'     => $itemId,
                'name'        => $row['name'],
                'kind'        => (int) $row['kind'],
                'content_qty' => $row['content_qty'],
                'barcode'     => $row['barcode'] === '' ? null : $row['barcode'],
                'unit_price'  => $row['unit_price'],
                'cost_price'  => $row['cost_price'],
                'sort'        => $sort,
                'deleted'     => 0,
            ];
            $packageId = (int) $row['package_id'];

            if ($packageId !== NEW_ENTRY && isset($existing[$packageId])) {
                if (!$this->db->table($this->table)->where('package_id', $packageId)->update($data)) {
                    return false;
                }
            } else {
                if (!$this->db->table($this->table)->insert($data)) {
                    return false;
                }
                $packageId = (int) $this->db->insertID();
            }

            $kept[] = $packageId;
            $ids[$row['index'] ?? $sort] = $packageId;
        }

        $removed = array_diff(array_keys($existing), $kept);

        if (!empty($removed)) {
            $this->db->table($this->table)->whereIn('package_id', $removed)->update(['deleted' => 1]);
        }

        return $ids;
    }

    /**
     * Suggestions for the sale/receiving search box. The value refers to the package.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public function getSearchSuggestions(string $search, int $limit = 25): array
    {
        $search = trim($search);

        if ($search === '') {
            return [];
        }

        $rows = $this->builder()
            ->select('item_packages.package_id, item_packages.name AS package_name, items.name AS item_name')
            ->join('items', 'items.item_id = item_packages.item_id')
            ->where('item_packages.deleted', 0)
            ->where('items.deleted', 0)
            ->groupStart()
                ->like('items.name', $search)
                ->orLike('item_packages.name', $search)
                ->orWhere('item_packages.barcode', $search)
                ->orWhere('items.item_number', $search)
            ->groupEnd()
            ->orderBy('items.name', 'asc')
            ->orderBy('item_packages.content_qty', 'asc')
            ->limit($limit)
            ->get()
            ->getResultArray();

        return array_map(
            static fn (array $row): array => [
                'value' => PACKAGE_SEARCH_PREFIX . $row['package_id'],
                'label' => $row['item_name'] . ' — ' . $row['package_name'],
            ],
            $rows
        );
    }
}
