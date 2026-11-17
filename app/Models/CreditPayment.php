<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Abono de un cliente a su cuenta de crédito.
 *
 * amount es en la moneda del abono (currency_id); exchange_rate y
 * amount_in_base registran la conversión a moneda base al momento del pago.
 */
class CreditPayment extends Model
{
    use HasFactory;

    protected $table = 'credit_payments';

    protected $fillable = [
        'company_id',
        'customer_id',
        'user_id',
        'currency_id',
        'payment_method_id',
        'amount',
        'exchange_rate',
        'amount_in_base',
        'reference',
    ];

    protected $casts = [
        'company_id' => 'int',
        'customer_id' => 'int',
        'user_id' => 'int',
        'currency_id' => 'int',
        'payment_method_id' => 'int',
        'amount' => 'float',
        'exchange_rate' => 'float',
        'amount_in_base' => 'float',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function currency()
    {
        return $this->belongsTo(Currency::class);
    }

    public function paymentMethod()
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function applications()
    {
        return $this->hasMany(CreditPaymentApplication::class);
    }
}
