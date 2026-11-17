<?php

use App\Filament\Resources\CompanyResource\Pages\EditCompany;
use App\Filament\Resources\CompanyResource\RelationManagers\ProductsRelationManager;
use App\Models\Company;
use App\Models\Department;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('a guest is redirected to the admin login', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

test('a non superadmin user cannot access the filament panel', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/admin')->assertForbidden();
});

test('the superadmin can access the filament panel', function () {
    $user = User::factory()->create();
    $user->forceFill(['is_superadmin' => true])->save();

    $this->actingAs($user)->get('/admin')->assertOk();
});

test('the superadmin can supervise the products of a company', function () {
    $joan = User::factory()->create();
    $joan->forceFill(['is_superadmin' => true])->save();

    $company = Company::factory()->create();
    $department = Department::factory()->create(['company_id' => $company->id]);
    $product = Product::factory()->create([
        'company_id' => $company->id,
        'department_id' => $department->id,
    ]);

    $this->actingAs($joan);

    Livewire::test(ProductsRelationManager::class, [
        'ownerRecord' => $company,
        'pageClass' => EditCompany::class,
    ])->assertCanSeeTableRecords([$product]);
});

test('the superadmin seeder creates Joan as superadmin', function () {
    $this->artisan('db:seed', ['--class' => SuperAdminSeeder::class]);

    $user = User::where('email', 'joan@admin.com')->first();

    expect($user)->not->toBeNull()
        ->and($user->is_superadmin)->toBeTrue();
});
