
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallet_deposits', function (Blueprint $table) {
            $table->enum('gateway', [
                'zarinpal',
                'zibal',
                'jibit',
                'c2c',
            ])->change();
        });
    }

    public function down(): void
    {
        if (DB::table('wallet_deposits')->where('gateway', 'jibit')->exists()) {
            throw new RuntimeException(
                'Cannot rollback: Jibit wallet deposits exist.'
            );
        }

        Schema::table('wallet_deposits', function (Blueprint $table) {
            $table->enum('gateway', [
                'zarinpal',
                'zibal',
                'c2c',
            ])->change();
        });
    }
};
