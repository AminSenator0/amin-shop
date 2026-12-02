
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Keep the existing PresaleOrder relationship.
        // Add the new orders relationship only if the column is missing.
        if (! Schema::hasColumn('presale_payments', 'order_id')) {
            Schema::table('presale_payments', function (Blueprint $table) {
                $table->foreignId('order_id')
                    ->nullable()
                    ->constrained('orders')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        // Intentionally empty to avoid deleting payment structure or data.
    }
};
