
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Remove duplicate phone numbers while keeping the smallest user ID.
        $duplicates = DB::table('users')
            ->select('phone')
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->groupBy('phone')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('phone');

        foreach ($duplicates as $phone) {
            $keepId = DB::table('users')
                ->where('phone', $phone)
                ->orderBy('id')
                ->value('id');

            DB::table('users')
                ->where('phone', $phone)
                ->where('id', '!=', $keepId)
                ->update(['phone' => null]);
        }

        // Add unique index only if it does not already exist.
        $indexExists = DB::select(
            "SHOW INDEX FROM users WHERE Key_name = 'users_phone_unique'"
        );

        if (empty($indexExists)) {
            Schema::table('users', function (Blueprint $table) {
                $table->unique('phone', 'users_phone_unique');
            });
        }
    }

    public function down(): void
    {
        $indexExists = DB::select(
            "SHOW INDEX FROM users WHERE Key_name = 'users_phone_unique'"
        );

        if (! empty($indexExists)) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique('users_phone_unique');
            });
        }
    }
};
