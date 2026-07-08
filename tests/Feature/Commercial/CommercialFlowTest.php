<?php

use App\Enums\DealNoteSource;
use App\Livewire\DealDetail;
use App\Models\ApiToken;
use App\Models\Deal;
use App\Models\DealNote;
use App\Models\Lead;
use App\Models\PipelineStage;
use App\Models\Tenant;
use App\Models\User;
use Livewire\Livewire;

beforeEach(fn () => $this->seed(\Database\Seeders\DatabaseSeeder::class));

function commercialToken(Tenant $tenant): string
{
    $plaintext = \Illuminate\Support\Str::random(40);
    ApiToken::create([
        'tenant_id' => $tenant->id,
        'name' => 'Test',
        'token' => hash('sha256', $plaintext),
    ]);

    return $plaintext;
}

it('runs the commercial flow from GPT Maker lead to won customer', function () {
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->businessOwner()->for($tenant)->create();
    $token = commercialToken($tenant);

    // 1. GPT Maker creates the lead + deal.
    $this->withToken($token)
        ->postJson('/api/gptmaker/event', [
            'event_type' => 'create_lead',
            'name' => 'Carla Dias',
            'phone' => '5511955554444',
            'email' => 'carla@obra.com',
            'company' => 'Obra Dias',
            'interest' => 'Mapeamento GPR',
        ])
        ->assertCreated();

    $lead = Lead::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('email', 'carla@obra.com')->firstOrFail();
    $deal = Deal::withoutGlobalScopes()->where('lead_id', $lead->id)->firstOrFail();

    // 2. A second event reuses the same deal (no duplicate).
    $this->withToken($token)
        ->postJson('/api/gptmaker/event', [
            'event_type' => 'request_proposal',
            'email' => 'carla@obra.com',
            'service_interest' => 'Locação de tubulação',
        ])
        ->assertCreated()
        ->assertJson(['deal_id' => $deal->id, 'stage' => 'qualificado']);

    expect(Deal::withoutGlobalScopes()->where('lead_id', $lead->id)->count())->toBe(1);

    // 3. request_proposal added a GPT Maker note and prepared the deal.
    expect(DealNote::withoutGlobalScopes()->where('deal_id', $deal->id)->where('source', DealNoteSource::Gptmaker->value)->exists())->toBeTrue()
        ->and($deal->fresh()->pipelineStage->slug)->toBe('qualificado');

    // 4. Make moves the deal to proposta_enviada (human sends the reviewed proposal).
    $this->withToken($token)
        ->patchJson('/api/deals/by-email/stage', [
            'email' => 'carla@obra.com',
            'stage_slug' => 'proposta_enviada',
        ])
        ->assertOk()
        ->assertJson(['ok' => true, 'stage' => 'proposta_enviada']);

    // 5. The follow-up command selects deals in proposta_enviada.
    \Illuminate\Support\Facades\DB::table('deals')->where('id', $deal->id)->update(['updated_at' => now()->subDays(2)]);
    $this->artisan('followup:send')->assertSuccessful();
    expect($deal->fresh()->followup_1_sent_at)->not->toBeNull();

    // 6. Once won, the deal shows up in the Clientes view.
    $wonStage = PipelineStage::where('slug', 'fechado_ganho')->firstOrFail();
    $deal->update(['pipeline_stage_id' => $wonStage->id]);

    $ids = Livewire::actingAs($owner)->test('pages::customers.index')->get('customers')->pluck('id');
    expect($ids)->toContain($deal->id);
});

it('still requires a loss reason when marking a deal as lost', function () {
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->businessOwner()->for($tenant)->create();
    $lead = Lead::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $owner->id]);
    $deal = Deal::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $owner->id, 'lead_id' => $lead->id]);

    Livewire::actingAs($owner)
        ->test(DealDetail::class)
        ->dispatch('openDealDetail', dealId: $deal->id)
        ->set('lossReason', '')
        ->call('markAsLost')
        ->assertHasErrors(['lossReason']);
});
