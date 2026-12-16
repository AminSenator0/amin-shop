
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            ALTER TABLE presale_extra_shippings
            MODIFY method ENUM('zarinpal', 'zibal', 'jibit', 'c2c', 'wallet') NOT NULL
        ");
    }

    public function down(): void
    {
        if (DB::table('presale_extra_shippings')->where('method', 'jibit')->exists()) {
            throw new RuntimeException(
                'Cannot remove Jibit while Jibit extra shipping payments exist.'
            );
        }

        DB::statement("
            ALTER TABLE presale_extra_shippings
            MODIFY method ENUM('zarinpal', 'zibal', 'c2c', 'wallet') NOT NULL
        ");
    }
};
