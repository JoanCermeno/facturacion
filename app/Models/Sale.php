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

	// ─── Cobranzas (crédito) ────────────────────────────

	/** Total abonado a la factura, en la moneda de la factura. */
	protected function paidAmount(): Attribute
	{
		return Attribute::make(get: function () {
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

			if ($this->due_date && $this->due_date->lt(now()->startOfDay())) {
				return 'vencida';
			}

			return $this->paid_amount > 0 ? 'parcial' : 'pendiente';
		});
	}
}
