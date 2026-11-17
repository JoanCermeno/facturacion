<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Seller;

class Company extends Model
{
    use HasFactory;
    
    protected $table = 'companies';
    
    protected $attributes = [
        'phone' => '0000-000-0000',
        'email' => 'ejemplo@empresa.com',
        'address' => 'Sin dirección registrada',
        'status' => 'trial',
        'valid_until' => null,
    ];

    protected $casts = [
        'valid_until' => 'date',
    ];

    protected $fillable = [
        'name',
        'address', 
        'phone',
        'email',
        'rif',
        'invoice_sequence',
        'auto_code_products',
        'auto_code_departments',
        'product_code_prefix',
        'department_code_prefix',
        'logo_path',
        'profit_formula',
        'status',
        'valid_until'   
    ];

    /**
     * Get the users for the company.
     */
    public function users()
    {
        return $this->hasMany(User::class, 'company_id');
    }

    /**
     * Get the products for the company.
     */
    public function products()
    {
        return $this->hasMany(Product::class, 'company_id');
    }

    /**
     * Get the sellers for the company.
     */
    public function sellers()
    {
        return $this->hasMany(Seller::class, 'company_id');
    }
}