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
        'companies_id' => 'int'
    ];

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'companies_id',     
    ];

    protected $hidden = [
        'password',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class, 'companies_id');
    }

    // AGREGA ESTA FUNCIÓN COMPLETA AL FINAL DE TU MODELO
    public function canAccessPanel(Panel $panel): bool
    {
        // Por ahora, dejemos que todos los que tengan cuenta entren.
        // Más adelante puedes poner: return $this->isAdmin();
        return true; 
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