<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Seeder;

class AssetSeeder extends Seeder
{
    public function run(): void
    {
        if (Asset::exists()) {
            return;
        }

        $admin = User::where('role', 'admin')->first();
        $employees = Employee::where('status', 'active')->orderBy('id')->get();

        $assets = [
            ['asset_tag' => 'LAP-001', 'name' => 'MacBook Pro 14"', 'category' => 'laptop', 'brand' => 'Apple', 'model' => 'M3 Pro', 'serial_number' => 'MBP14-001', 'purchase_date' => '2025-06-01', 'purchase_cost' => 189000, 'warranty_expires' => '2028-06-01', 'status' => 'available'],
            ['asset_tag' => 'LAP-002', 'name' => 'ThinkPad X1 Carbon', 'category' => 'laptop', 'brand' => 'Lenovo', 'model' => 'Gen 11', 'serial_number' => 'TPX1-002', 'purchase_date' => '2025-04-15', 'purchase_cost' => 125000, 'warranty_expires' => '2028-04-15', 'status' => 'available'],
            ['asset_tag' => 'MON-001', 'name' => 'Dell 27" Monitor', 'category' => 'monitor', 'brand' => 'Dell', 'model' => 'U2722D', 'serial_number' => 'DL27-001', 'purchase_date' => '2025-03-10', 'purchase_cost' => 32000, 'warranty_expires' => '2027-03-10', 'status' => 'available'],
            ['asset_tag' => 'MOB-001', 'name' => 'iPhone 15', 'category' => 'mobile', 'brand' => 'Apple', 'model' => '128GB', 'serial_number' => 'IPH15-001', 'purchase_date' => '2025-08-01', 'purchase_cost' => 79900, 'warranty_expires' => '2026-08-01', 'status' => 'available'],
            ['asset_tag' => 'ACC-001', 'name' => 'Logitech MX Keys', 'category' => 'accessory', 'brand' => 'Logitech', 'model' => 'MX Keys', 'serial_number' => null, 'purchase_date' => '2025-02-01', 'purchase_cost' => 9500, 'warranty_expires' => null, 'status' => 'available'],
            ['asset_tag' => 'DESK-001', 'name' => 'Ergonomic Office Chair', 'category' => 'furniture', 'brand' => 'Featherlite', 'model' => 'Optima', 'serial_number' => null, 'purchase_date' => '2024-11-01', 'purchase_cost' => 18000, 'warranty_expires' => null, 'status' => 'maintenance', 'notes' => 'Armrest repair pending'],
        ];

        foreach ($assets as $row) {
            Asset::create($row);
        }

        if (! $admin || $employees->isEmpty()) {
            return;
        }

        $assignable = Asset::where('status', 'available')->take(3)->get();

        foreach ($assignable as $i => $asset) {
            $employee = $employees[$i % $employees->count()];

            AssetAssignment::create([
                'asset_id' => $asset->id,
                'employee_id' => $employee->id,
                'assigned_by' => $admin->id,
                'assigned_at' => now()->subDays(30 - ($i * 5)),
                'assign_notes' => 'Issued for daily work use.',
            ]);

            $asset->update(['status' => 'assigned']);
        }

        // One returned assignment for history demo
        $returnedAsset = Asset::where('status', 'available')->first();

        if ($returnedAsset && $employees->count() > 1) {
            AssetAssignment::create([
                'asset_id' => $returnedAsset->id,
                'employee_id' => $employees[1]->id,
                'assigned_by' => $admin->id,
                'assigned_at' => now()->subMonths(6),
                'returned_at' => now()->subMonths(2),
                'assign_notes' => 'Temporary project laptop.',
                'return_notes' => 'Returned in good condition.',
            ]);
        }
    }
}
