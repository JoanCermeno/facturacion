<?php

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function companyUser(array $companyAttrs = [], array $userAttrs = []): User
{
    $company = Company::factory()->create($companyAttrs);

    return User::factory()->create(array_merge(['company_id' => $company->id], $userAttrs));
}

test('an active company within its valid_until can access protected routes', function () {
    $user = companyUser(['status' => 'active', 'valid_until' => now()->addMonth()->toDateString()]);

    $this->actingAs($user)->getJson('/api/profile')->assertOk();
});

test('a trial company without valid_until can access protected routes', function () {
    $user = companyUser(['status' => 'trial', 'valid_until' => null]);

    $this->actingAs($user)->getJson('/api/profile')->assertOk();
});

test('a suspended company gets 402 with the agreed contract body', function () {
    $user = companyUser(['status' => 'suspended', 'valid_until' => now()->addMonth()->toDateString()]);

    $this->actingAs($user)->getJson('/api/profile')
        ->assertStatus(402)
        ->assertJsonStructure(['message', 'company_status', 'valid_until'])
        ->assertJson(['company_status' => 'suspended']);
});

test('a company past its valid_until gets 402', function () {
    $user = companyUser(['status' => 'active', 'valid_until' => now()->subDay()->toDateString()]);

    $this->actingAs($user)->getJson('/api/profile')->assertStatus(402);
});

test('a company whose valid_until is today still has access', function () {
    $user = companyUser(['status' => 'active', 'valid_until' => now()->toDateString()]);

    $this->actingAs($user)->getJson('/api/profile')->assertOk();
});

test('a superadmin without company bypasses the saas check', function () {
    $user = User::factory()->create(['company_id' => null]);
    $user->forceFill(['is_superadmin' => true])->save();

    $this->actingAs($user)->getJson('/api/profile')->assertOk();
});
