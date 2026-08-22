<?php

namespace App\Services;

use App\Enums\DealNoteSource;
use App\Enums\GptmakerEventType;
use App\Enums\LeadSource;
use App\Models\Deal;
use App\Models\DealNote;
use App\Models\Lead;
use App\Models\PipelineStage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GptmakerEventService
{
    /**
     * Handles a commercial event coming from GPT Maker for the given tenant owner.
     *
     * @param  array<string, mixed>  $data
     * @return array{status: string, event_type: string, lead_id: int, deal_id: int, stage: string}
     */
    public function handle(User $owner, GptmakerEventType $eventType, array $data): array
    {
        return DB::transaction(function () use ($owner, $eventType, $data) {
            $lead = $this->resolveOrCreateLead($owner, $data);
            $deal = $this->resolveOrCreateDeal($owner, $lead, $data);

            $this->applyEvent($owner, $eventType, $deal, $data);

            return [
                'status' => 'ok',
                'event_type' => $eventType->value,
                'lead_id' => $lead->id,
                'deal_id' => $deal->id,
                'stage' => $deal->fresh()->pipelineStage->slug,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveOrCreateLead(User $owner, array $data): Lead
    {
        $tenantId = $owner->tenant_id;
        $phone = $this->normalizePhone($data['phone'] ?? null);
        $email = $data['email'] ?? null;

        $lead = null;

        if ($phone) {
            $lead = Lead::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where(fn ($query) => $query
                    ->where('phone', $phone)
                    ->orWhere('phone', '+'.ltrim($phone, '+')))
                ->first();
        }

        if (! $lead && $email) {
            $lead = Lead::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('email', $email)
                ->first();
        }

        if ($lead) {
            $lead->fill(array_filter([
                'company' => $lead->company ?: ($data['company'] ?? null),
                'phone' => $lead->phone ?: $phone,
                'city' => $lead->city ?: ($data['city'] ?? null),
                'state' => $lead->state ?: ($data['state'] ?? null),
            ], fn ($value) => $value !== null));
            $lead->save();

            return $lead;
        }

        return Lead::create([
            'tenant_id' => $tenantId,
            'user_id' => $owner->id,
            'name' => $data['name'] ?? 'Contato via GPT Maker',
            'company' => $data['company'] ?? null,
            'email' => $email ?: sprintf('gptmaker-%s@sem-email.internal', Str::uuid()),
            'phone' => $phone,
            'city' => $data['city'] ?? null,
            'state' => $data['state'] ?? null,
            'source' => LeadSource::Whatsapp,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveOrCreateDeal(User $owner, Lead $lead, array $data): Deal
    {
        $activeDeal = Deal::withoutGlobalScopes()
            ->where('tenant_id', $owner->tenant_id)
            ->where('lead_id', $lead->id)
            ->whereHas('pipelineStage', fn ($query) => $query->where('is_terminal', false))
            ->latest()
            ->first();

        if ($activeDeal) {
            return $activeDeal;
        }

        $firstStage = PipelineStage::where('is_terminal', false)->orderBy('sort_order')->firstOrFail();

        $title = $data['deal_title']
            ?? $data['interest']
            ?? $data['service_interest']
            ?? 'Oportunidade via GPT Maker'.($lead->company ? " - {$lead->company}" : '');

        return Deal::create([
            'tenant_id' => $owner->tenant_id,
            'lead_id' => $lead->id,
            'user_id' => $owner->id,
            'pipeline_stage_id' => $firstStage->id,
            'title' => $title,
            'value' => '0',
            'sort_order' => 0,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function applyEvent(User $owner, GptmakerEventType $eventType, Deal $deal, array $data): void
    {
        $proposalRequested = $eventType === GptmakerEventType::RequestProposal
            || filter_var($data['proposal_requested'] ?? false, FILTER_VALIDATE_BOOLEAN);

        match (true) {
            $eventType === GptmakerEventType::CreateLead => $this->advanceToStage($deal, 'contatado'),
            $eventType === GptmakerEventType::QualifyLead => $this->advanceToStage($deal, 'qualificado'),
            $proposalRequested => $this->advanceToStage($deal, 'qualificado'),
            default => null,
        };

        $this->addNote($owner, $eventType, $deal, $data);

        if ($proposalRequested) {
            $this->triggerMakeProposal($deal, $data);
        }
    }

    private function advanceToStage(Deal $deal, string $slug): void
    {
        $target = PipelineStage::where('slug', $slug)->first();

        if (! $target) {
            return;
        }

        $current = $deal->pipelineStage;

        // Never regress a deal and never touch a closed (terminal) deal.
        if ($current && ($current->is_terminal || $current->sort_order >= $target->sort_order)) {
            return;
        }

        $deal->update(['pipeline_stage_id' => $target->id]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function addNote(User $owner, GptmakerEventType $eventType, Deal $deal, array $data): void
    {
        $lines = ["🤖 GPT Maker — {$eventType->label()}"];

        foreach ([
            'interest' => 'Interesse',
            'service_interest' => 'Serviço de interesse',
            'handoff_reason' => 'Motivo do handoff',
            'message' => 'Mensagem',
            'conversation_summary' => 'Resumo da conversa',
            'external_conversation_id' => 'ID da conversa',
            'channel' => 'Canal',
        ] as $field => $label) {
            if (! empty($data[$field])) {
                $lines[] = "{$label}: {$data[$field]}";
            }
        }

        if (! empty($data['technical_details'])) {
            $details = is_array($data['technical_details'])
                ? json_encode($data['technical_details'], JSON_UNESCAPED_UNICODE)
                : $data['technical_details'];
            $lines[] = "Detalhes técnicos: {$details}";
        }

        $lines[] = 'Data: '.now()->format('d/m/Y H:i');

        DealNote::create([
            'tenant_id' => $owner->tenant_id,
            'deal_id' => $deal->id,
            'user_id' => $owner->id,
            'body' => implode("\n", $lines),
            'source' => DealNoteSource::Gptmaker,
        ]);
    }

    /**
     * Fires the Make.com CRM_Agente_Proposta webhook to generate the proposal document.
     * Runs outside the DB transaction and fails silently — a webhook timeout must never
     * roll back the lead/deal creation that already succeeded.
     *
     * @param  array<string, mixed>  $data
     */
    private function triggerMakeProposal(Deal $deal, array $data): void
    {
        $webhookUrl = config('services.make.proposal_webhook_url');

        if (! $webhookUrl) {
            return;
        }

        $lead = $deal->lead;
        $technical = is_array($data['technical_details'] ?? null) ? $data['technical_details'] : [];

        $payload = [
            'name'         => $lead?->name ?? ($data['name'] ?? null),
            'email'        => $lead?->email ?? ($data['email'] ?? null),
            'company'      => $lead?->company ?? ($data['company'] ?? null),
            'phone'        => $lead?->phone ?? ($data['phone'] ?? null),
            'city'         => $lead?->city ?? ($data['city'] ?? null),
            'state'        => $lead?->state ?? ($data['state'] ?? null),
            'area_m2'      => $technical['area_m2'] ?? $deal->area_m2 ?? 0,
            'description'  => $data['conversation_summary']
                ?? $data['message']
                ?? $data['interest']
                ?? $deal->description
                ?? '',
            'profundidade' => $technical['profundidade'] ?? $technical['depth'] ?? '',
            'deal_id'      => $deal->id,
            'lead_id'      => $deal->lead_id,
        ];

        rescue(fn () => Http::timeout(10)->post($webhookUrl, $payload));
    }

    private function normalizePhone(?string $phone): ?string
    {
        if (! $phone) {
            return null;
        }

        $cleaned = preg_replace('/[^\d+]/', '', $phone);

        if ($cleaned === '' || $cleaned === '+') {
            return null;
        }

        if (! str_starts_with($cleaned, '+')) {
            $cleaned = '+'.$cleaned;
        }

        return $cleaned;
    }
}
