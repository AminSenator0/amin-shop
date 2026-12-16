
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('presale_payments', function (Blueprint $table) {
            $table->enum('method', [
                'zarinpal',
                'zibal',
                'jibit',
                'c2c',
                'wallet',
            ])->nullable(false)->change();
        });
    }

    public function down(): void
    {
        if (DB::table('presale_payments')->where('method', 'jibit')->exists()) {
            throw new RuntimeException(
                'Cannot rollback: Jibit presale payments exist.'
            );
        }

        Schema::table('presale_payments', function (Blueprint $table) {
            $table->enum('method', [
                'zarinpal',
                'zibal',
                'c2c',
                'wallet',
            ])->nullable(false)->change();
        });
    }
};
