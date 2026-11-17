<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Aplicación (total o parcial) de un abono a una factura a crédito.
 * amount siempre en la moneda de la factura (S7).
 */
class CreditPaymentApplication extends Model
{
    use HasFactory;

    protected $table = 'credit_payment_applications';

    protected $fillable = [
        'credit_payment_id',
        'sale_id',
        'amount',
    ];

    protected $casts = [
        'credit_payment_id' => 'int',
        'sale_id' => 'int',
        'amount' => 'float',
    ];

    public function creditPayment()
    {
        return $this->belongsTo(CreditPayment::class);
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }
}
