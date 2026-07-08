<?php

use App\Models\ApiToken;
use App\Models\Deal;
use App\Models\DealNote;
use App\Models\PipelineStage;
use App\Models\Tenant;
use App\Models\User;

beforeEach(fn () => $this->seed(\Database\Seeders\DatabaseSeeder::class));

function bearerToken(Tenant $tenant): string
{
    $plaintext = \Illuminate\Support\Str::random(40);
    ApiToken::create([
        'tenant_id' => $tenant->id,
        'name' => 'Test',
        'token' => hash('sha256', $plaintext),
    ]);

    return $plaintext;
}

it('rejects requests without a bearer token', function () {
    $this->postJson('/api/deals/1/notes', ['content' => 'x', 'source' => 'manual'])
        ->assertUnauthorized();
});

it('rejects an invalid bearer token', function () {
    $this->withToken('invalid-token-value')
        ->postJson('/api/deals/1/notes', ['content' => 'x', 'source' => 'manual'])
        ->assertUnauthorized();
});

it('rejects a token whose tenant has no business owner', function () {
    $tenant = Tenant::factory()->create();
    User::factory()->salesperson()->for($tenant)->create();
    $token = bearerToken($tenant);

    $this->withToken($token)
        ->postJson('/api/deals/1/notes', ['content' => 'x', 'source' => 'manual'])
        ->assertUnauthorized()
        ->assertJson(['message' => 'Tenant sem responsável ativo.']);
});

it('acts as the business owner even when the deal belongs to a salesperson', function () {
    $tenant = Tenant::factory()->create();
    $businessOwner = User::factory()->businessOwner()->for($tenant)->create();
    $salesperson = User::factory()->salesperson()->for($tenant)->create();
    $token = bearerToken($tenant);

    $stage = PipelineStage::where('slug', 'contatado')->first();
    $deal = Deal::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $salesperson->id,
        'pipeline_stage_id' => $stage->id,
    ]);

    $this->withToken($token)
        ->postJson("/api/deals/{$deal->id}/notes", [
            'content' => 'Nota via API.',
            'source' => 'agent',
        ])
        ->assertCreated();

    $note = DealNote::withoutGlobalScopes()->where('deal_id', $deal->id)->first();
    expect($note->user_id)->toBe($businessOwner->id);
});
