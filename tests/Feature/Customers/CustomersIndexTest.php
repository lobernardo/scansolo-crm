<?php

use App\Models\Deal;
use App\Models\Lead;
use App\Models\Tenant;
use App\Models\User;
use Livewire\Livewire;

beforeEach(fn () => $this->seed(\Database\Seeders\DatabaseSeeder::class));

function customerOwner(?Tenant $tenant = null): User
{
    $tenant ??= Tenant::factory()->create();

    return User::factory()->businessOwner()->for($tenant)->create();
}

function wonDealFor(User $owner, array $leadOverrides = []): Deal
{
    $lead = Lead::factory()->create(array_merge([
        'tenant_id' => $owner->tenant_id,
        'user_id' => $owner->id,
    ], $leadOverrides));

    return Deal::factory()->won()->create([
        'tenant_id' => $owner->tenant_id,
        'user_id' => $owner->id,
        'lead_id' => $lead->id,
    ]);
}

it('renders the customers page for an authenticated user', function () {
    $owner = customerOwner();

    $this->actingAs($owner)
        ->get('/customers')
        ->assertSuccessful()
        ->assertSee('Clientes');
});

it('lists only deals in the fechado_ganho stage', function () {
    $owner = customerOwner();
    $wonDeal = wonDealFor($owner, ['name' => 'Cliente Ganhador']);

    Livewire::actingAs($owner)
        ->test('pages::customers.index')
        ->assertSee('Cliente Ganhador')
        ->assertSet('search', '');

    $ids = Livewire::actingAs($owner)->test('pages::customers.index')->get('customers')->pluck('id');
    expect($ids)->toContain($wonDeal->id);
});

it('does not list deals that are not won', function () {
    $owner = customerOwner();

    $activeLead = Lead::factory()->create(['tenant_id' => $owner->tenant_id, 'user_id' => $owner->id, 'name' => 'Lead Ativo']);
    $activeDeal = Deal::factory()->create([
        'tenant_id' => $owner->tenant_id,
        'user_id' => $owner->id,
        'lead_id' => $activeLead->id,
    ]);

    $lostLead = Lead::factory()->create(['tenant_id' => $owner->tenant_id, 'user_id' => $owner->id, 'name' => 'Lead Perdido']);
    $lostDeal = Deal::factory()->lost()->create([
        'tenant_id' => $owner->tenant_id,
        'user_id' => $owner->id,
        'lead_id' => $lostLead->id,
    ]);

    $ids = Livewire::actingAs($owner)->test('pages::customers.index')->get('customers')->pluck('id');

    expect($ids)->not->toContain($activeDeal->id)
        ->and($ids)->not->toContain($lostDeal->id);
});

it('enforces tenant isolation', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $ownerA = customerOwner($tenantA);
    $ownerB = customerOwner($tenantB);

    $dealA = wonDealFor($ownerA, ['name' => 'Cliente A']);
    $dealB = wonDealFor($ownerB, ['name' => 'Cliente B']);

    $ids = Livewire::actingAs($ownerA)->test('pages::customers.index')->get('customers')->pluck('id');

    expect($ids)->toContain($dealA->id)
        ->and($ids)->not->toContain($dealB->id);
});

it('filters customers by search across lead and deal fields', function () {
    $owner = customerOwner();
    $matching = wonDealFor($owner, ['name' => 'Construtora Alfa', 'company' => 'Alfa Ltda', 'email' => 'alfa@example.com']);
    $other = wonDealFor($owner, ['name' => 'Empresa Beta', 'company' => 'Beta SA', 'email' => 'beta@example.com']);

    $ids = Livewire::actingAs($owner)
        ->test('pages::customers.index')
        ->set('search', 'Alfa')
        ->get('customers')
        ->pluck('id');

    expect($ids)->toContain($matching->id)
        ->and($ids)->not->toContain($other->id);
});
