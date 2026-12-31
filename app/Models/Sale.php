<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * Class Sale
 * 
 * @property int $id
 * @property int|null $cash_register_id
 * @property int $user_id
 * @property int $client_id
 * @property int|null $seller_id
 * @property int $company_id
 * @property int $invoice_id
 * @property float $commission_percentage
 * @property float $total
 * @property string $status
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Sale extends Model
{
	use HasFactory;

	protected $table = 'sales';

	protected $casts = [
		'user_id' => 'int',
		'client_id' => 'int',
		'seller_id' => 'int',
		'company_id' => 'int',
		'invoice_id' => 'int',
		'cash_register_id' => 'int',
		'currency_id' => 'int',
		'commission_percentage' => 'float',
		'total' => 'float',
		'due_date' => 'date',
		'exchange_rates_snapshot' => 'array',
		'change_amount' => 'decimal:2',
	];

	protected $fillable = [
		'user_id',
		'client_id',
		'seller_id',
		'company_id',
		'invoice_id',
		'cash_register_id',
		'currency_id',
		'commission_percentage',
		'total',
		'status',
		'payment_type',
		'due_date',
		'exchange_rates_snapshot',
		'change_currency_id',
		'change_amount',
	];

	// ─── Relaciones existentes ──────────────────────────
	public function user()
	{
		return $this->belongsTo(User::class);
	}

	public function customer()
	{
		return $this->belongsTo(Customer::class, 'client_id');
	}

	public function seller()
	{
		return $this->belongsTo(Seller::class);
	}

	public function company()
	{
		return $this->belongsTo(Company::class, 'company_id');
	}

	public function invoice()
	{
		return $this->belongsTo(Invoice::class);
	}

	// ─── Relaciones nuevas (POS) ────────────────────────
	public function cashRegister()
	{
		return $this->belongsTo(CashRegister::class);
	}

	public function items()
	{
		return $this->hasMany(SaleItem::class);
	}

	public function payments()
	{
		return $this->hasMany(SalePayment::class);
	}

	public function creditPaymentApplications()
	{
		return $this->hasMany(CreditPaymentApplication::class);
	}
	public function changeCurrency()
	{
		return $this->belongsTo(Currency::class, 'change_currency_id');
	}



	// ─── Cobranzas (crédito) ────────────────────────────
	protected function paidAmount(): Attribute
{
    return Attribute::make(get: function () {
        // Contado: pagada al instante (balance = 0)
        if ($this->payment_type !== 'credito') {
            return round((float) $this->total, 2);
        }

        $sum = $this->relationLoaded('creditPaymentApplications')
            ? $this->creditPaymentApplications->sum('amount')
            : $this->creditPaymentApplications()->sum('amount');

        return round((float) $sum, 2);
    });
}

	
	/** Saldo pendiente de la factura. */
	protected function balance(): Attribute
	{
		return Attribute::make(get: fn () => round((float) $this->total - $this->paid_amount, 2));
	}

	/**
	 * Estado de cobranza calculado (S4): nunca se almacena.
	 * pendiente | parcial | pagada | vencida — null para ventas de contado.
	 */
protected function creditStatus(): Attribute
{
    return Attribute::make(get: function () {
        if ($this->payment_type !== 'credito') {
            return null;
        }
        if ($this->balance <= 0) {
            return 'pagada';
        }
        // Comparamos fechas (texto) en hora de Caracas
        if ($this->due_date && $this->due_date->toDateString() < now('America/Caracas')->toDateString()) {
            return 'vencida';
        }
        return $this->paid_amount > 0 ? 'parcial' : 'pendiente';
    });
}

/** Filtra por el estado calculado (misma lógica que creditStatus). */
public function scopeCreditStatus($query, string $status)
{
    $paid  = '(select coalesce(sum(a.amount), 0) from credit_payment_applications a where a.sale_id = sales.id)';
    $today = now('America/Caracas')->toDateString();

    $query->where('sales.payment_type', 'credito');

    return match ($status) {
        'pagada'    => $query->whereRaw("(sales.total - $paid) <= 0"),
        'vencida'   => $query->whereRaw("(sales.total - $paid) > 0")->where('sales.due_date', '<', $today),
        'parcial'   => $query->whereRaw("(sales.total - $paid) > 0 and $paid > 0")->where('sales.due_date', '>=', $today),
        'pendiente' => $query->whereRaw("$paid = 0")->where('sales.due_date', '>=', $today),
    };
}

}
