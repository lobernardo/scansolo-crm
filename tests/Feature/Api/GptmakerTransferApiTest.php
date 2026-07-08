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

function gptmakerToken(Tenant $tenant): string
{
    $plaintext = \Illuminate\Support\Str::random(40);
    ApiToken::create([
        'tenant_id' => $tenant->id,
        'name' => 'Test',
        'token' => hash('sha256', $plaintext),
    ]);

    return $plaintext;
}

function makeLeadWithDeal(Tenant $tenant, string $phone): Deal
{
    $owner = User::factory()->businessOwner()->for($tenant)->create();
    $lead = Lead::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $owner->id,
        'phone' => $phone,
    ]);
    $stage = PipelineStage::where('slug', 'contatado')->first();

    return Deal::factory()->create([
        'tenant_id' => $tenant->id,
        'lead_id' => $lead->id,
        'user_id' => $owner->id,
        'pipeline_stage_id' => $stage->id,
    ]);
}

it('rejects unauthenticated transfer requests', function () {
    $this->postJson('/api/gptmaker/transfer', [
        'phone' => '+5511999999999',
        'name' => 'Fulano',
    ])->assertUnauthorized();
});

it('creates an agent note on the most recent deal matched by phone', function () {
    $tenant = Tenant::factory()->create();
    $deal = makeLeadWithDeal($tenant, '+5511999999999');
    $token = gptmakerToken($tenant);

    $this->withToken($token)
        ->postJson('/api/gptmaker/transfer', [
            'phone' => '5511999999999',
            'name' => 'Fulano de Tal',
            'summary' => 'Cliente pediu atendimento humano.',
        ])
        ->assertOk()
        ->assertJson(['status' => 'ok', 'deal_id' => $deal->id]);

    $note = DealNote::withoutGlobalScopes()->where('deal_id', $deal->id)->first();
    expect($note)->not->toBeNull();
    expect($note->source)->toBe(DealNoteSource::Agent);
    expect($note->body)->toContain('Fulano de Tal');
});

it('does not match leads from another tenant', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    User::factory()->businessOwner()->for($tenantA)->create();
    $dealB = makeLeadWithDeal($tenantB, '+5511999999999');

    $tokenA = gptmakerToken($tenantA);

    $this->withToken($tokenA)
        ->postJson('/api/gptmaker/transfer', [
            'phone' => '5511999999999',
            'name' => 'Cross Tenant',
        ])
        ->assertOk()
        ->assertJson(['note' => 'lead not found']);

    expect(DealNote::withoutGlobalScopes()->where('deal_id', $dealB->id)->exists())->toBeFalse();
});

it('returns ok with a note when lead is not found', function () {
    $tenant = Tenant::factory()->create();
    User::factory()->businessOwner()->for($tenant)->create();
    $token = gptmakerToken($tenant);

    $this->withToken($token)
        ->postJson('/api/gptmaker/transfer', [
            'phone' => '+5511000000000',
            'name' => 'Desconhecido',
        ])
        ->assertOk()
        ->assertJson(['note' => 'lead not found']);
});
