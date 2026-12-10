<?php

namespace Database\Seeders;

use App\Models\CoreCellFactor;
use App\Models\Customer;
use App\Models\Machine;
use App\Models\Material;
use App\Models\Product;
use App\Models\ProductionLine;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $units = collect([
            ['code' => 'KG', 'name' => 'Kilogram'],
            ['code' => 'ROLL', 'name' => 'Roll'],
            ['code' => 'M2', 'name' => 'Meter Persegi'],
            ['code' => 'PCS', 'name' => 'Pieces'],
            ['code' => 'DRUM', 'name' => 'Drum'],
            ['code' => 'LITER', 'name' => 'Liter'],
            ['code' => 'SET', 'name' => 'Set'],
        ])->mapWithKeys(fn ($unit) => [$unit['code'] => Unit::firstOrCreate(['code' => $unit['code']], ['name' => $unit['name']])->id]);

        $this->seedMaterials($units);
        $this->seedCells();
        $this->seedProductionLines();
        $this->seedPartners($units);
        $this->seedUsers();
    }

    private function seedMaterials($units): void
    {
        $papers = [
            ['Medium 105 GSM', 'MEDIUM', 105, 0.170, 0.75, 0.985],
            ['Medium 110 GSM', 'MEDIUM', 110, 0.180, 0.65, 0.986],
            ['Medium 115 GSM', 'MEDIUM', 115, 0.190, 0.45, 0.988],
            ['Medium 125 GSM', 'MEDIUM', 125, 0.205, 0.25, 0.990],
            ['Medium 140 GSM', 'MEDIUM', 140, 0.225, -0.20, 0.993],
            ['Medium 150 GSM', 'MEDIUM', 150, 0.240, -0.40, 0.994],
            ['Medium 175 GSM', 'MEDIUM', 175, 0.280, -0.80, 0.995],
            ['Medium 200 GSM', 'MEDIUM', 200, 0.315, -1.10, 0.996],
            ['Medium 400 GSM', 'MEDIUM', 400, 0.560, -1.80, 0.995],
            ['Kraft 125 GSM', 'KRAFT', 125, 0.190, 0.00, 0.985],
            ['Kraft 140 GSM', 'KRAFT', 140, 0.210, -0.50, 0.988],
            ['Kraft 150 GSM', 'KRAFT', 150, 0.220, -0.60, 0.989],
            ['Kraft 175 GSM', 'KRAFT', 175, 0.260, -1.20, 0.992],
            ['Kraft 200 GSM', 'KRAFT', 200, 0.300, -1.50, 0.994],
            ['Kraft 250 GSM', 'KRAFT', 250, 0.365, -1.70, 0.995],
            ['Kraft 275 GSM', 'KRAFT', 275, 0.400, -1.80, 0.995],
            ['Kraft 300 GSM', 'KRAFT', 300, 0.435, -1.85, 0.995],
            ['White Kraft 140 GSM', 'WHITE_KRAFT', 140, 0.200, -0.45, 0.989],
            ['White Kraft 150 GSM', 'WHITE_KRAFT', 150, 0.215, -0.55, 0.990],
            ['White Kraft 175 GSM', 'WHITE_KRAFT', 175, 0.255, -1.15, 0.992],
            ['White Kraft 200 GSM', 'WHITE_KRAFT', 200, 0.290, -1.45, 0.994],
            ['Chipboard 300 GSM', 'CHIPBOARD', 300, 0.420, -1.55, 0.995],
            ['Chipboard 350 GSM', 'CHIPBOARD', 350, 0.490, -1.65, 0.995],
            ['Chipboard 400 GSM', 'CHIPBOARD', 400, 0.560, -1.80, 0.995],
            ['Chipboard 425 GSM', 'CHIPBOARD', 425, 0.600, -1.90, 0.995],
            ['Chipboard 450 GSM', 'CHIPBOARD', 450, 0.640, -2.00, 0.996],
            ['Chipboard 500 GSM', 'CHIPBOARD', 500, 0.710, -2.05, 0.996],
            ['Chipboard 600 GSM', 'CHIPBOARD', 600, 0.850, -2.10, 0.996],
        ];

        $prefix = ['MEDIUM' => 'MED', 'KRAFT' => 'KRF', 'WHITE_KRAFT' => 'WKR', 'CHIPBOARD' => 'CHB'];
        $price = ['MEDIUM' => 7750, 'KRAFT' => 8500, 'WHITE_KRAFT' => 9000, 'CHIPBOARD' => 6500];

        foreach ($papers as [$name, $type, $gsm, $caliper, $dAlpha, $kFactor]) {
            Material::create([
                'sku' => 'KRT-'.$prefix[$type].'-'.$gsm,
                'name' => $name,
                'category' => 'PAPER_ROLL',
                'paper_type' => $type,
                'gsm' => $gsm,
                'caliper_mm' => $caliper,
                'd_alpha' => $dAlpha,
                'k_factor' => $kFactor,
                'roll_width_mm' => in_array($type, ['CHIPBOARD'], true) ? 1250 : 1300,
                'unit_id' => $units['KG'],
                'min_stock' => 2000,
                'last_purchase_price' => $price[$type],
                'avg_price' => $price[$type],
            ]);
        }

        $glues = [
            ['GLU-ECK-01', 'ALFA BOND 5108 CE (Core)', 20000],
            ['GLU-ECK-02', 'YONA 2679 High-Speed Core', 21000],
            ['GLU-LAM-01', 'PVA Laminating High-Tack', 22000],
            ['GLU-SIKU-01', 'REKATINDO 1274 Angleboard', 19500],
        ];

        foreach ($glues as [$sku, $name, $gluePrice]) {
            Material::create([
                'sku' => $sku,
                'name' => $name,
                'category' => 'GLUE',
                'unit_id' => $units['KG'],
                'min_stock' => 200,
                'last_purchase_price' => $gluePrice,
                'avg_price' => $gluePrice,
            ]);
        }

        Material::create([
            'sku' => 'PKG-PLT-01',
            'name' => 'Palet Kayu 1200 x 1000 mm',
            'category' => 'PACKAGING',
            'unit_id' => $units['PCS'],
            'min_stock' => 20,
            'avg_price' => 75000,
        ]);
    }

    private function seedCells(): void
    {
        foreach (config('honeycomb.cells') as $cell) {
            CoreCellFactor::firstOrCreate(
                ['code' => $cell['code']],
                [
                    'cell_size_mm' => $cell['cell_size_mm'],
                    'b_factor' => $cell['b'],
                    'f_factor' => $cell['f'],
                    'alpha_deg' => $cell['alpha'],
                    'core_density_factor' => 1,
                    'pipe_label' => $cell['pipe'],
                    'is_active' => true,
                ]
            );
        }
    }

    private function seedProductionLines(): void
    {
        $lines = [
            ['LN-ECK-1', 'Mesin ECK Lini 1', 'ECK', 300, 400, 500, 80, 16, 3, 285000, 425000],
            ['LN-ECK-2', 'Mesin ECK Lini 2', 'ECK', 300, 400, 500, 80, 16, 3, 285000, 425000],
            ['LN-LAM-1', 'Mesin Laminating Lini 1', 'LAMINATING', 7, 11, 15, 80, 16, 4, 270000, 380000],
            ['LN-LAM-2', 'Mesin Laminating Lini 2', 'LAMINATING', 7, 11, 15, 80, 16, 4, 270000, 380000],
            ['LN-POT-1', 'Potong Papan Kecil', 'CUTTING', 6, 15, 25, 80, 8, 2, 128000, 170000],
            ['LN-CNC-1', 'CNC Router', 'CNC', 4, 6, 10, 80, 8, 2, 95000, 140000],
            ['LN-ASM-1', 'Stasiun Assembling', 'ASSEMBLING', 0, 0, 0, 80, 8, 3, 70000, 64000],
            ['LN-SIKU-1', 'Mesin Siku / Angleboard', 'ANGLEBOARD', 5, 11, 17, 80, 8, 3, 200000, 276000],
            ['LN-SLIT-1', 'Mesin Slitter', 'SLITTING', 15, 25, 35, 85, 8, 2, 90000, 120000],
            ['LN-PRS-1', 'Mesin Press Pallet', 'PRESS', 250, 350, 450, 85, 8, 2, 110000, 150000],
        ];

        foreach ($lines as [$code, $name, $type, $min, $avg, $max, $eff, $hours, $sdm, $opex, $capex]) {
            $line = ProductionLine::firstOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'process_type' => $type,
                    'speed_min' => $min,
                    'speed_avg' => $avg,
                    'speed_max' => $max,
                    'efficiency_pct' => $eff,
                    'hours_per_day' => $hours,
                    'standard_sdm' => $sdm,
                    'opex_per_hour' => $opex,
                    'capex_per_hour' => $capex,
                ]
            );

            Machine::firstOrCreate(
                ['code' => 'MC-'.$code],
                [
                    'production_line_id' => $line->id,
                    'name' => $name,
                    'process_type' => $type,
                    'capacity_per_hour' => $avg,
                    'standard_sdm' => $sdm,
                ]
            );
        }
    }

    private function seedPartners($units): void
    {
        $customers = [
            ['CUS-001', 'PT FAJAR DINAMIKA SEJAHTERA', '01.234.567.8-001.000', 30, 'Jakarta'],
            ['CUS-002', 'PT GATRA MAPAN', '02.345.678.9-002.000', 45, 'Bekasi'],
            ['CUS-003', 'PT ADIWRAKSA ATYANTA', '03.456.789.0-003.000', 14, 'Tangerang'],
        ];

        foreach ($customers as [$code, $name, $npwp, $term, $city]) {
            Customer::firstOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'npwp' => $npwp,
                    'payment_term_days' => $term,
                    'address' => "Kawasan Industri {$city}",
                    'shipping_address' => "Gudang {$city}",
                    'phone' => '021-5550'.substr($code, -3),
                    'is_active' => true,
                ]
            );
        }

        $suppliers = [
            ['SUP-001', 'PT Indah Kiat Pulp & Paper Tbk', 30],
            ['SUP-002', 'PT Fajar Surya Wisesa Tbk', 45],
            ['SUP-003', 'Mekabox International', 30],
            ['SUP-004', 'Rekatindo', 14],
        ];

        foreach ($suppliers as [$code, $name, $term]) {
            Supplier::firstOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'payment_term_days' => $term,
                    'address' => 'Indonesia',
                    'is_active' => true,
                ]
            );
        }

        $products = [
            ['PRD-CORE-BL', 'Honeycomb Core BL 15 mm', 'CORE', 'M2', 1000, 1300, 15, 15],
            ['PRD-BOARD-BL', 'Honeycomb Board BL 20 mm', 'BOARD', 'PCS', 2000, 1200, 20, 15],
            ['PRD-PALLET-01', 'Paper Pallet 1200 x 1000 mm', 'PALLET', 'SET', 1200, 1000, 100, 15],
            ['PRD-EDGE-5050', 'Edge Protector 50 x 50 mm', 'EDGE_PROTECTOR', 'PCS', 1000, 50, 5, 0],
            ['PRD-DIECUT-01', 'Die-Cut Packaging Custom', 'DIE_CUT', 'PCS', 500, 300, 20, 10],
        ];

        foreach ($products as [$sku, $name, $category, $unit, $length, $width, $thickness, $cell]) {
            Product::firstOrCreate(
                ['sku' => $sku],
                [
                    'name' => $name,
                    'category' => $category,
                    'unit_id' => $units[$unit],
                    'length_mm' => $length,
                    'width_mm' => $width,
                    'thickness_mm' => $thickness,
                    'cell_size_mm' => $cell ?: null,
                    'std_selling_price' => 0,
                    'is_active' => true,
                ]
            );
        }
    }

    private function seedUsers(): void
    {
        $permissions = [
            'view_any_quotation', 'view_quotation', 'create_quotation', 'update_quotation', 'delete_quotation',
            'view_any_sales_order', 'create_sales_order', 'update_sales_order', 'delete_sales_order',
            'view_any_customer_purchase_order', 'view_customer_purchase_order', 'create_customer_purchase_order', 'update_customer_purchase_order', 'delete_customer_purchase_order',
            'view_any_work_order', 'create_work_order', 'update_work_order', 'delete_work_order',
            'view_any_production_log', 'create_production_log', 'update_production_log', 'delete_production_log',
            'view_any_material', 'create_material', 'update_material', 'delete_material',
            'view_any_stock_movement', 'view_any_delivery_order', 'create_delivery_order', 'update_delivery_order', 'delete_delivery_order',
            'view_any_purchase_order', 'create_purchase_order', 'update_purchase_order', 'delete_purchase_order',
            'view_any_goods_receipt', 'create_goods_receipt', 'update_goods_receipt', 'delete_goods_receipt',
            'view_any_invoice', 'create_invoice', 'update_invoice', 'delete_invoice',
            'view_any_supplier_delivery_memo', 'view_supplier_delivery_memo', 'create_supplier_delivery_memo',
            'update_supplier_delivery_memo', 'delete_supplier_delivery_memo',
            'manage-users', 'manage-roles',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $roles = [
            'super_admin' => [
                'view_any_quotation', 'view_quotation', 'create_quotation', 'update_quotation', 'delete_quotation',
                'view_any_sales_order', 'create_sales_order', 'update_sales_order', 'delete_sales_order',
                'view_any_customer_purchase_order', 'view_customer_purchase_order', 'create_customer_purchase_order', 'update_customer_purchase_order', 'delete_customer_purchase_order',
                'view_any_work_order', 'create_work_order', 'update_work_order', 'delete_work_order',
                'view_any_production_log', 'create_production_log', 'update_production_log', 'delete_production_log',
                'view_any_material', 'create_material', 'update_material', 'delete_material',
                'view_any_stock_movement', 'view_any_delivery_order', 'create_delivery_order', 'update_delivery_order', 'delete_delivery_order',
                'view_any_purchase_order', 'create_purchase_order', 'update_purchase_order', 'delete_purchase_order',
                'view_any_goods_receipt', 'create_goods_receipt', 'update_goods_receipt', 'delete_goods_receipt',
                'view_any_invoice', 'create_invoice', 'update_invoice', 'delete_invoice',
                'view_any_supplier_delivery_memo', 'view_supplier_delivery_memo', 'create_supplier_delivery_memo',
                'update_supplier_delivery_memo', 'delete_supplier_delivery_memo',
                // Super admin can manage roles and permissions
                'manage-users', 'manage-roles',
            ],
            'marketing' => [
                'view_any_quotation', 'view_quotation', 'create_quotation', 'update_quotation',
                'view_any_sales_order', 'create_sales_order',
                'view_any_customer_purchase_order', 'view_customer_purchase_order', 'create_customer_purchase_order', 'update_customer_purchase_order',
            ],
            'ppic' => [
                'view_any_sales_order', 'view_any_work_order', 'create_work_order', 'update_work_order',
                'view_any_production_log',
            ],
            'produksi' => [
                'view_any_work_order', 'view_any_production_log', 'create_production_log', 'update_production_log',
            ],
            'gudang' => [
                'view_any_material', 'view_any_stock_movement', 'view_any_purchase_order', 'view_any_goods_receipt',
                'view_any_delivery_order', 'create_delivery_order', 'update_delivery_order',
                'view_any_supplier_delivery_memo', 'view_supplier_delivery_memo',
            ],
            'purchasing' => [
                'view_any_material', 'view_any_purchase_order', 'create_purchase_order', 'update_purchase_order',
                'view_any_goods_receipt', 'create_goods_receipt',
                'view_any_supplier_delivery_memo', 'view_supplier_delivery_memo', 'create_supplier_delivery_memo', 'update_supplier_delivery_memo',
            ],
            'manager' => [
                'view_any_quotation', 'view_quotation', 'create_quotation', 'update_quotation',
                'view_any_sales_order', 'create_sales_order', 'update_sales_order',
                'view_any_customer_purchase_order', 'view_customer_purchase_order', 'create_customer_purchase_order', 'update_customer_purchase_order',
                'view_any_work_order', 'create_work_order', 'update_work_order',
                'view_any_production_log', 'create_production_log', 'update_production_log',
                'view_any_material', 'create_material', 'update_material',
                'view_any_stock_movement', 'view_any_delivery_order', 'create_delivery_order', 'update_delivery_order',
                'view_any_purchase_order', 'create_purchase_order', 'update_purchase_order',
                'view_any_goods_receipt', 'create_goods_receipt', 'update_goods_receipt',
                'view_any_invoice', 'create_invoice', 'update_invoice',
                'view_any_supplier_delivery_memo', 'view_supplier_delivery_memo', 'create_supplier_delivery_memo', 'update_supplier_delivery_memo',
                // Manager can view and create but NOT manage roles/users
            ],
        ];

        foreach ($roles as $roleName => $rolePermissions) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $role->syncPermissions($rolePermissions);
        }

        // 2 dummy accounts per role
        $roleEmails = [
            'super_admin' => [
                ['email' => 'admin@honicel.co.id', 'name' => 'Administrator ERP'],
                ['email' => 'supervisor@honicel.co.id', 'name' => 'Super Admin Deputy'],
            ],
            'marketing' => [
                ['email' => 'marketing1@honicel.co.id', 'name' => 'Marketing Staff 1'],
                ['email' => 'marketing2@honicel.co.id', 'name' => 'Marketing Staff 2'],
            ],
            'ppic' => [
                ['email' => 'ppic1@honicel.co.id', 'name' => 'PPIC Staff 1'],
                ['email' => 'ppic2@honicel.co.id', 'name' => 'PPIC Staff 2'],
            ],
            'produksi' => [
                ['email' => 'produksi1@honicel.co.id', 'name' => 'Operator Produksi 1'],
                ['email' => 'produksi2@honicel.co.id', 'name' => 'Operator Produksi 2'],
            ],
            'gudang' => [
                ['email' => 'gudang1@honicel.co.id', 'name' => 'Kepala Gudang 1'],
                ['email' => 'gudang2@honicel.co.id', 'name' => 'Kepala Gudang 2'],
            ],
            'purchasing' => [
                ['email' => 'purchasing1@honicel.co.id', 'name' => 'Purchasing 1'],
                ['email' => 'purchasing2@honicel.co.id', 'name' => 'Purchasing 2'],
            ],
            'manager' => [
                ['email' => 'manager1@honicel.co.id', 'name' => 'Manager 1'],
                ['email' => 'manager2@honicel.co.id', 'name' => 'Manager 2'],
            ],
        ];

        $defaultPassword = 'password';

        foreach ($roleEmails as $roleName => $emails) {
            foreach ($emails as $emailData) {
                $user = User::firstOrCreate(
                    ['email' => $emailData['email']],
                    ['name' => $emailData['name'], 'password' => Hash::make($defaultPassword)]
                );
                $user->syncRoles([$roleName]);
            }
        }
    }
}