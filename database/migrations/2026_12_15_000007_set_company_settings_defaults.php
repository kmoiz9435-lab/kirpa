<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $row = DB::table('settings')->first();
        $defaults = [
            'company_name' => 'SINDH SHAHBAZ INDUSTRIES',
            'company_address' => 'Plot No# F-10 Near Labour Colony SITE area Hyderabad.',
        ];

        if (! $row) {
            DB::table('settings')->insert(array_merge($defaults, [
                'currency' => 'PKR',
                'date_format' => 'd M Y',
                'timezone' => 'Asia/Karachi',
                'created_at' => now(),
                'updated_at' => now(),
            ]));
            return;
        }

        $updates = [];
        if (empty($row->company_name) || $row->company_name === 'TradeAxis') {
            $updates['company_name'] = $defaults['company_name'];
        }
        if (empty($row->company_address)) {
            $updates['company_address'] = $defaults['company_address'];
        }
        if ($updates !== []) {
            $updates['updated_at'] = now();
            DB::table('settings')->where('id', $row->id)->update($updates);
        }
    }

    public function down(): void
    {
        // Leave user-configured settings intact on rollback.
    }
};
