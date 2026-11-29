<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('presale_products', function (Blueprint $table) {
            $table->string('print_status', 40)->default('pending_start')->after('penalty_amount');
            $table->date('release_date')->nullable()->after('print_status');
        });
    }

    public function down(): void
    {
        Schema::table('presale_products', function (Blueprint $table) {
            $table->dropColumn(['print_status', 'release_date']);
        });
    }
};