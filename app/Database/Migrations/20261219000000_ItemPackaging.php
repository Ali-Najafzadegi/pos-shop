<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Three-form stock (open / sealed package / sealed carton) and base units.
 *
 * - items.base_unit: 0 = count, 1 = weight (quantities in kg, 3 decimals = grams),
 *   2 = volume (quantities in litres, 3 decimals = millilitres).
 * - item_packages: any number of sealed package sizes per item (e.g. 0.5 kg pack,
 *   1 kg pack, 10 kg tin), each with its own barcode and prices. content_qty is the
 *   amount of base unit inside one package.
 * - item_package_quantities: number of sealed packages per stock location.
 *   The open (loose) stock stays in item_quantities.
 * - sales_items / receivings_items / inventory get package_id (NULL = open stock).
 * - sales_package_openings: packages opened to cover a bulk sale.
 * - Money stays stored in rial; money_display_factor = 10 shows it in toman.
 */
class ItemPackaging extends Migration
{
    private const NEW_SETTINGS = [
        'money_display_factor' => '10',
        'scale_enabled'        => '0',
        'scale_baud_rate'      => '9600',
        'scale_pattern'        => '',
        'scale_unit'           => 'kg',
    ];

    public function up(): void
    {
        $this->forge->addColumn('items', [
            'base_unit' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'null'       => false,
                'default'    => 0,
                'after'      => 'item_type',
            ],
        ]);

        $this->forge->addField([
            'package_id'  => ['type' => 'INT', 'constraint' => 10, 'auto_increment' => true],
            'item_id'     => ['type' => 'INT', 'constraint' => 10, 'null' => false],
            'name'        => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => false],
            'kind'        => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
            'content_qty' => ['type' => 'DECIMAL', 'constraint' => '15,3', 'null' => false],
            'barcode'     => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'unit_price'  => ['type' => 'DECIMAL', 'constraint' => '15,2', 'null' => true],
            'cost_price'  => ['type' => 'DECIMAL', 'constraint' => '15,2', 'null' => false, 'default' => 0],
            'sort'        => ['type' => 'INT', 'constraint' => 5, 'null' => false, 'default' => 0],
            'deleted'     => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
        ]);
        $this->forge->addKey('package_id', true);
        $this->forge->addKey('item_id');
        $this->forge->addKey('barcode');
        $this->forge->addForeignKey('item_id', 'items', 'item_id', '', '', 'item_packages_ibfk_1');
        $this->forge->createTable('item_packages', true, ['ENGINE' => 'InnoDB']);

        $this->forge->addField([
            'package_id'  => ['type' => 'INT', 'constraint' => 10, 'null' => false],
            'location_id' => ['type' => 'INT', 'constraint' => 11, 'null' => false],
            'quantity'    => ['type' => 'DECIMAL', 'constraint' => '15,3', 'null' => false, 'default' => 0],
        ]);
        $this->forge->addKey(['package_id', 'location_id'], true);
        $this->forge->addForeignKey('package_id', 'item_packages', 'package_id', '', '', 'item_package_quantities_ibfk_1');
        $this->forge->addForeignKey('location_id', 'stock_locations', 'location_id', '', '', 'item_package_quantities_ibfk_2');
        $this->forge->createTable('item_package_quantities', true, ['ENGINE' => 'InnoDB']);

        $packageColumn = [
            'package_id' => ['type' => 'INT', 'constraint' => 10, 'null' => true, 'default' => null],
        ];
        $this->forge->addColumn('sales_items', $packageColumn);
        $this->forge->addColumn('receivings_items', $packageColumn);
        $this->forge->addColumn('inventory', $packageColumn);

        $this->forge->addField([
            'sale_id'     => ['type' => 'INT', 'constraint' => 10, 'null' => false],
            'item_id'     => ['type' => 'INT', 'constraint' => 10, 'null' => false],
            'package_id'  => ['type' => 'INT', 'constraint' => 10, 'null' => false],
            'location_id' => ['type' => 'INT', 'constraint' => 11, 'null' => false],
            'quantity'    => ['type' => 'DECIMAL', 'constraint' => '15,3', 'null' => false],
            'content_qty' => ['type' => 'DECIMAL', 'constraint' => '15,3', 'null' => false],
        ]);
        $this->forge->addKey(['sale_id', 'package_id', 'location_id'], true);
        $this->forge->addForeignKey('sale_id', 'sales', 'sale_id', '', '', 'sales_package_openings_ibfk_1');
        $this->forge->addForeignKey('package_id', 'item_packages', 'package_id', '', '', 'sales_package_openings_ibfk_2');
        $this->forge->createTable('sales_package_openings', true, ['ENGINE' => 'InnoDB']);

        $builder = $this->db->table('app_config');

        foreach (self::NEW_SETTINGS as $key => $value) {
            if ($builder->where('key', $key)->countAllResults() === 0) {
                $builder->insert(['key' => $key, 'value' => $value]);
            }
        }

        // Display money in toman (stored values stay rial).
        $builder->where('key', 'currency_symbol')->whereIn('value', ['ریال', '$'])->update(['value' => 'تومان']);

        // Weights are kept in kg with 3 decimals (= grams).
        $builder->where('key', 'quantity_decimals')->whereIn('value', ['0', '1', '2'])->update(['value' => '3']);

        if (function_exists('service')) {
            service('cache')->delete('settings');
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('sales_package_openings', true);
        $this->forge->dropColumn('inventory', 'package_id');
        $this->forge->dropColumn('receivings_items', 'package_id');
        $this->forge->dropColumn('sales_items', 'package_id');
        $this->forge->dropTable('item_package_quantities', true);
        $this->forge->dropTable('item_packages', true);
        $this->forge->dropColumn('items', 'base_unit');

        $this->db->table('app_config')->whereIn('key', array_keys(self::NEW_SETTINGS))->delete();
        $this->db->table('app_config')->where('key', 'currency_symbol')->where('value', 'تومان')->update(['value' => 'ریال']);
    }
}
