<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

// para que el panel del filamen funcione y me de acceso.
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;

class User extends Authenticatable implements FilamentUser
{
    use HasApiTokens, Notifiable, HasFactory;

    protected $table = 'users';

    protected $casts = [
        'company_id' => 'int',
        'is_superadmin' => 'bool',
    ];

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'company_id',     
    ];

    protected $hidden = [
        'password',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    // Solo el super admin (Joan) entra al panel de supervisión.
    // is_superadmin se asigna únicamente por seeder (forceFill), nunca por API.
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_superadmin === true;
    }

    // Helpers para checkear rol
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isCashier(): bool
    {
        return $this->role === 'cashier';
    }
}