<?php

use App\Enums\DealNoteSource;
use App\Models\ApiToken;
use App\Models\Deal;
use App\Models\DealNote;
use App\Models\Lead;
use App\Models\PipelineStage;
use App\Models\Tenant;
use App\Models\User;

beforeEach(fn () => $this->seed(\Database\Seeders\DatabaseSeeder::class));

function gptmakerEventToken(Tenant $tenant): string
{
    $plaintext = \Illuminate\Support\Str::random(40);
    ApiToken::create([
        'tenant_id' => $tenant->id,
        'name' => 'Test',
        'token' => hash('sha256', $plaintext),
    ]);

    return $plaintext;
}

it('rejects unauthenticated event requests', function () {
    $this->postJson('/api/gptmaker/event', [
        'event_type' => 'create_lead',
        'name' => 'Fulano',
        'phone' => '+5511999999999',
    ])->assertUnauthorized();
});

it('returns a validation error for an invalid payload', function () {
    $tenant = Tenant::factory()->create();
    User::factory()->businessOwner()->for($tenant)->create();
    $token = gptmakerEventToken($tenant);

    $this->withToken($token)
        ->postJson('/api/gptmaker/event', ['event_type' => 'not_a_real_event'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('event_type');
});

it('creates a lead and deal within the tenant on create_lead', function () {
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->businessOwner()->for($tenant)->create();
    $token = gptmakerEventToken($tenant);

    $this->withToken($token)
        ->postJson('/api/gptmaker/event', [
            'event_type' => 'create_lead',
            'name' => 'Maria Souza',
            'phone' => '5511988887777',
            'company' => 'Souza Engenharia',
            'interest' => 'Mapeamento GPR',
        ])
        ->assertCreated()
        ->assertJson(['status' => 'ok', 'event_type' => 'create_lead']);

    $lead = Lead::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('phone', '+5511988887777')->first();
    expect($lead)->not->toBeNull()
        ->and($lead->name)->toBe('Maria Souza');

    $deal = Deal::withoutGlobalScopes()->where('lead_id', $lead->id)->first();
    expect($deal)->not->toBeNull();
});

it('reuses the existing active deal instead of creating a duplicate', function () {
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->businessOwner()->for($tenant)->create();
    $token = gptmakerEventToken($tenant);

    $lead = Lead::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $owner->id, 'phone' => '+5511988887777']);
    $stage = PipelineStage::where('slug', 'contatado')->first();
    $existing = Deal::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $owner->id,
        'lead_id' => $lead->id,
        'pipeline_stage_id' => $stage->id,
    ]);

    $this->withToken($token)
        ->postJson('/api/gptmaker/event', [
            'event_type' => 'qualify_lead',
            'phone' => '5511988887777',
        ])
        ->assertCreated()
        ->assertJson(['deal_id' => $existing->id]);

    expect(Deal::withoutGlobalScopes()->where('lead_id', $lead->id)->count())->toBe(1);
});

it('moves the deal to qualificado and adds a note on request_proposal', function () {
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->businessOwner()->for($tenant)->create();
    $token = gptmakerEventToken($tenant);

    $lead = Lead::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $owner->id, 'phone' => '+5511988887777']);
    $stage = PipelineStage::where('slug', 'contatado')->first();
    $deal = Deal::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $owner->id,
        'lead_id' => $lead->id,
        'pipeline_stage_id' => $stage->id,
    ]);

    $this->withToken($token)
        ->postJson('/api/gptmaker/event', [
            'event_type' => 'request_proposal',
            'phone' => '5511988887777',
            'service_interest' => 'Locação de tubulação',
        ])
        ->assertCreated()
        ->assertJson(['stage' => 'qualificado']);

    expect($deal->fresh()->pipelineStage->slug)->toBe('qualificado');

    $note = DealNote::withoutGlobalScopes()->where('deal_id', $deal->id)->latest('id')->first();
    expect($note)->not->toBeNull()
        ->and($note->source)->toBe(DealNoteSource::Gptmaker);
});

it('records a handoff note on transfer_to_human without changing stage', function () {
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->businessOwner()->for($tenant)->create();
    $token = gptmakerEventToken($tenant);

    $lead = Lead::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $owner->id, 'phone' => '+5511988887777']);
    $stage = PipelineStage::where('slug', 'contatado')->first();
    $deal = Deal::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $owner->id,
        'lead_id' => $lead->id,
        'pipeline_stage_id' => $stage->id,
    ]);

    $this->withToken($token)
        ->postJson('/api/gptmaker/event', [
            'event_type' => 'transfer_to_human',
            'phone' => '5511988887777',
            'handoff_reason' => 'Cliente quer negociar preço',
        ])
        ->assertCreated()
        ->assertJson(['stage' => 'contatado']);

    expect($deal->fresh()->pipelineStage->slug)->toBe('contatado');

    $note = DealNote::withoutGlobalScopes()->where('deal_id', $deal->id)->latest('id')->first();
    expect($note->source)->toBe(DealNoteSource::Gptmaker)
        ->and($note->body)->toContain('Cliente quer negociar preço');
});

it('does not touch leads or deals from another tenant', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $ownerA = User::factory()->businessOwner()->for($tenantA)->create();
    $ownerB = User::factory()->businessOwner()->for($tenantB)->create();
    $tokenA = gptmakerEventToken($tenantA);

    $leadB = Lead::factory()->create(['tenant_id' => $tenantB->id, 'user_id' => $ownerB->id, 'phone' => '+5511988887777']);

    $this->withToken($tokenA)
        ->postJson('/api/gptmaker/event', [
            'event_type' => 'create_lead',
            'name' => 'Cross Tenant',
            'phone' => '5511988887777',
        ])
        ->assertCreated();

    // A new lead is created for tenant A; tenant B's lead is untouched and remains alone.
    expect(Lead::withoutGlobalScopes()->where('tenant_id', $tenantA->id)->where('phone', '+5511988887777')->exists())->toBeTrue()
        ->and(Deal::withoutGlobalScopes()->where('lead_id', $leadB->id)->count())->toBe(0);
});
