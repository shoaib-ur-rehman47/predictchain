<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Table;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class TableSeeder extends Seeder
{
    public function run(): void
    {
        $branch = Branch::where('slug', 'gulshan-main')->first();
        if (! $branch) {
            return;
        }
        foreach (range(1, 12) as $n) {
            Table::firstOrCreate(
                ['branch_id' => $branch->id, 'number' => 'T-'.str_pad((string) $n, 2, '0', STR_PAD_LEFT)],
                ['seats' => $n <= 4 ? 2 : ($n <= 10 ? 4 : 6), 'qr_token' => Str::random(48), 'is_active' => true],
            );
        }
    }
}
