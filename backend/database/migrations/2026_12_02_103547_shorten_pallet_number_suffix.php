<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->renumber('/^(PLT-\d{6}-)0(\d{2})$/D', '${1}${2}');
    }

    public function down(): void
    {
        $this->renumber('/^(PLT-\d{6}-)(\d{2})$/D', '${1}0${2}');
    }

    private function renumber(string $pattern, string $replacement): void
    {
        DB::transaction(function () use ($pattern, $replacement) {
            DB::table('machines')->orderBy('id')->lockForUpdate()->first();
            foreach (DB::table('b3_pallets')->select('id', 'pallet_number')->lazyById() as $pallet) {
                $number = preg_replace($pattern, $replacement, $pallet->pallet_number);
                if ($number !== $pallet->pallet_number) {
                    DB::table('b3_pallets')->where('id', $pallet->id)->update(['pallet_number' => $number]);
                }
            }
        });
    }
};
