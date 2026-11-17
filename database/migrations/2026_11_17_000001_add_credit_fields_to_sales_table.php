<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->enum('payment_type', ['contado', 'credito'])->default('contado')->after('status');
            $table->date('due_date')->nullable()->after('payment_type');
            $table->unsignedBigInteger('currency_id')->nullable()->after('due_date');

            $table->foreign('currency_id')->references('id')->on('currencies')->onUpdate('cascade');
            $table->index(['company_id', 'payment_type', 'due_date'], 'sales_collections_index');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropForeign(['currency_id']);
            $table->dropIndex('sales_collections_index');
            $table->dropColumn(['payment_type', 'due_date', 'currency_id']);
        });
    }
};
