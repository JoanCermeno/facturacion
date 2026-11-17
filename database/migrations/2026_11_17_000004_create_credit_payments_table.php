<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Abonos de clientes a su cuenta de crédito (S2/S6).
        // amount: en la moneda del abono (currency_id).
        // exchange_rate / amount_in_base: tasa registrada al momento del abono (S7).
        Schema::create('credit_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('currency_id');
            $table->unsignedBigInteger('payment_method_id');
            $table->decimal('amount', 12, 2);
            $table->decimal('exchange_rate', 15, 6);
            $table->decimal('amount_in_base', 12, 2);
            $table->string('reference', 4)->nullable();
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            $table->foreign('customer_id')->references('id')->on('customers')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onUpdate('cascade');
            $table->foreign('currency_id')->references('id')->on('currencies')->onUpdate('cascade');
            $table->foreign('payment_method_id')->references('id')->on('payment_methods')->onUpdate('cascade');

            $table->index(['company_id', 'customer_id'], 'credit_payments_customer_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_payments');
    }
};
