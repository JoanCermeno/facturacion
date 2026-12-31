<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sales', 'exchange_rates_snapshot')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->json('exchange_rates_snapshot')->nullable();
            });
        }

        if (! Schema::hasColumn('sales', 'change_currency_id')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->foreignId('change_currency_id')->nullable()
                      ->constrained('currencies')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('sales', 'change_amount')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->decimal('change_amount', 12, 2)->default(0);
            });
        }
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('change_currency_id');
            $table->dropColumn(['exchange_rates_snapshot', 'change_amount']);
        });
    }
};
