<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Aplicación de un abono a una factura específica (S2/S6).
        // amount: en la moneda de la factura (S7).
        Schema::create('credit_payment_applications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('credit_payment_id');
            $table->unsignedBigInteger('sale_id');
            $table->decimal('amount', 12, 2);
            $table->timestamps();

            $table->foreign('credit_payment_id')->references('id')->on('credit_payments')->onDelete('cascade');
            $table->foreign('sale_id')->references('id')->on('sales')->onDelete('cascade');

            $table->unique(['credit_payment_id', 'sale_id'], 'credit_payment_application_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_payment_applications');
    }
};
