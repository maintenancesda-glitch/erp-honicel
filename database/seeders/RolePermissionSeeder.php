<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolePermissionSeeder extends Seeder
{
    /**
     * Semua role boleh melihat semua menu (view only), sedangkan hak
     * create/update/delete tetap dibatasi sesuai daftar per role.
     */
    public function run(): void
    {
        $viewPermissions = collect([
            'core_cell_factor', 'customer', 'customer_purchase_order', 'delivery_order', 'goods_receipt',
            'invoice', 'machine', 'machine_part', 'material', 'product', 'production_line', 'production_log', 'purchase_order',
            'quotation', 'sales_order', 'stock_movement', 'supplier', 'supplier_delivery_memo', 'unit', 'work_order',
        ])->flatMap(fn (string $resource) => ["view_any_{$resource}", "view_{$resource}"])->all();

        $permissions = [
            'view_any_quotation', 'view_quotation', 'create_quotation', 'update_quotation', 'delete_quotation',
            'view_any_sales_order', 'create_sales_order', 'update_sales_order', 'delete_sales_order',
            'view_any_customer_purchase_order', 'view_customer_purchase_order', 'create_customer_purchase_order', 'update_customer_purchase_order', 'delete_customer_purchase_order',
            'view_any_work_order', 'create_work_order', 'update_work_order', 'delete_work_order',
            'view_any_production_log', 'create_production_log', 'update_production_log', 'delete_production_log',
            'view_any_production_line', 'view_any_core_cell_factor',
            'view_any_material', 'create_material', 'update_material', 'delete_material',
            'view_any_stock_movement', 'view_any_delivery_order', 'create_delivery_order', 'update_delivery_order', 'delete_delivery_order',
            'view_any_purchase_order', 'create_purchase_order', 'update_purchase_order', 'delete_purchase_order',
            'view_any_goods_receipt', 'create_goods_receipt', 'update_goods_receipt', 'delete_goods_receipt',
            'view_any_invoice', 'create_invoice', 'update_invoice', 'delete_invoice',
            'view_any_supplier_delivery_memo', 'view_supplier_delivery_memo', 'create_supplier_delivery_memo',
            'update_supplier_delivery_memo', 'delete_supplier_delivery_memo',
            // Invoice supplier (AP) & pembayaran — tidak masuk $viewPermissions
            // agar tidak otomatis diberikan ke semua role.
            'view_any_supplier_invoice', 'view_supplier_invoice', 'create_supplier_invoice',
            'update_supplier_invoice', 'delete_supplier_invoice',
            'view_any_payment', 'view_payment',
            'manage-users', 'manage-roles',
        ];

        foreach (array_unique([...$permissions, ...$viewPermissions]) as $permission) {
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
                'view_any_supplier_invoice', 'view_supplier_invoice', 'create_supplier_invoice',
                'update_supplier_invoice', 'delete_supplier_invoice',
                'view_any_payment', 'view_payment',
                // Super admin can manage roles and permissions
                'manage-users', 'manage-roles',
            ],
            'marketing' => [
                'view_any_quotation', 'view_quotation', 'create_quotation', 'update_quotation',
                'view_any_sales_order', 'create_sales_order',
                'view_any_customer_purchase_order', 'view_customer_purchase_order', 'create_customer_purchase_order', 'update_customer_purchase_order',
                'view_any_payment', 'view_payment',
            ],
            'ppic' => [
                'view_any_sales_order', 'view_any_work_order', 'create_work_order', 'update_work_order',
                'view_any_production_log', 'view_any_production_line',
            ],
            'produksi' => [
                'view_any_work_order', 'create_work_order', 'view_any_production_log', 'create_production_log', 'update_production_log',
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
                'view_any_supplier_invoice', 'view_supplier_invoice', 'create_supplier_invoice', 'update_supplier_invoice',
                'view_any_payment', 'view_payment',
            ],
            'manager' => [
                'view_any_quotation', 'view_quotation', 'create_quotation', 'update_quotation',
                'view_any_sales_order', 'create_sales_order', 'update_sales_order',
                'view_any_customer_purchase_order', 'view_customer_purchase_order', 'create_customer_purchase_order', 'update_customer_purchase_order',
                'view_any_work_order', 'create_work_order', 'update_work_order',
                'view_any_production_log', 'create_production_log', 'update_production_log',
                'view_any_production_line', 'view_any_core_cell_factor',
                'view_any_material', 'create_material', 'update_material',
                'view_any_stock_movement', 'view_any_delivery_order', 'create_delivery_order', 'update_delivery_order',
                'view_any_purchase_order', 'create_purchase_order', 'update_purchase_order',
                'view_any_goods_receipt', 'create_goods_receipt', 'update_goods_receipt',
                'view_any_invoice', 'create_invoice', 'update_invoice',
                'view_any_supplier_delivery_memo', 'view_supplier_delivery_memo', 'create_supplier_delivery_memo', 'update_supplier_delivery_memo',
                'view_any_supplier_invoice', 'view_supplier_invoice', 'create_supplier_invoice', 'update_supplier_invoice',
                'view_any_payment', 'view_payment',
                // Manager can view and create but NOT manage roles/users
            ],
            // Keuangan: pencatat & memantau tagihan (AR/AP) plus jejak pembayaran.
            // Baca dokumen sumber tagihan (Sales Order, Surat Jalan, Purchase
            // Order) sudah masuk $viewPermissions untuk seluruh role; hapus/void
            // tagihan sengaja tidak diberikan.
            'finance' => [
                'view_any_invoice', 'view_invoice', 'create_invoice', 'update_invoice',
                'view_any_supplier_invoice', 'view_supplier_invoice', 'create_supplier_invoice', 'update_supplier_invoice',
                'view_any_payment', 'view_payment',
                'view_any_sales_order', 'view_sales_order',
                'view_any_delivery_order', 'view_delivery_order',
                'view_any_purchase_order', 'view_purchase_order',
            ],
        ];

        foreach ($roles as $roleName => $rolePermissions) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $role->syncPermissions(array_unique([...$viewPermissions, ...$rolePermissions]));
        }
    }
}
