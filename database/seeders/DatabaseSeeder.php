<?php

namespace Database\Seeders;

use App\Models\CustomerOrder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        foreach ([
            ['ORD-1001', 'shipped', '2026-10-29', 'Wireless headphones'],
            ['ORD-1002', 'delayed', '2026-11-02', 'Ceramic pour-over set'],
            ['ORD-1003', 'processing', '2026-10-31', 'Everyday backpack'],
            ['ORD-1004', 'delivered', '2026-10-21', 'Insulated travel mug'],
            ['ORD-1005', 'shipped', '2026-10-28', 'Desk lamp'],
            ['ORD-1006', 'processing', '2026-11-01', 'Notebook bundle'],
        ] as [$orderRef, $status, $etaDate, $itemSummary]) {
            CustomerOrder::updateOrCreate(
                ['order_ref' => $orderRef],
                ['status' => $status, 'eta_date' => $etaDate, 'item_summary' => $itemSummary],
            );
        }
    }
}
