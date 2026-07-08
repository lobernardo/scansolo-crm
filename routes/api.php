<?php

use App\Http\Controllers\Api\DealByEmailStageController;
use App\Http\Controllers\Api\DealNoteController;
use App\Http\Controllers\Api\DealStageController;
use App\Http\Controllers\Api\GptmakerEventController;
use App\Http\Controllers\Api\GptmakerTransferController;
use App\Http\Controllers\Api\InboundLeadController;
use App\Http\Controllers\WhatsappWebhookController;
use Illuminate\Support\Facades\Route;

// Legacy Evolution API webhook — disabled by config (services.evolution_api.enabled) and
// fail-closed with a mandatory x-webhook-secret when explicitly enabled. Not part of the
// target architecture (GPT Maker + Z-API is the active conversational channel).
Route::post('/webhook/whatsapp', WhatsappWebhookController::class)->name('webhook.whatsapp');

// GPT Maker → CRM ingress. Every external write endpoint requires a per-tenant Bearer token
// and is rate limited.
Route::middleware(['api.bearer', 'throttle:60,1'])->group(function () {
    // Commercial events from GPT Maker (create_lead, qualify_lead, request_proposal,
    // transfer_to_human, register_unanswered_question). See docs/api-commercial-integration.md.
    Route::post('/gptmaker/event', GptmakerEventController::class)->name('gptmaker.event');
    // Legacy narrow handoff endpoint — equivalent to event_type=transfer_to_human. Kept for
    // backward compatibility with the already-deployed GPT Maker onTransfer webhook.
    Route::post('/gptmaker/transfer', GptmakerTransferController::class)->name('gptmaker.transfer');
    Route::post('/leads/inbound', InboundLeadController::class)->name('api.leads.inbound');
    Route::patch('/deals/by-email/stage', DealByEmailStageController::class)->name('api.deals.by-email.stage');
    Route::patch('/deals/{deal}/stage', DealStageController::class)->name('api.deals.stage');
    Route::post('/deals/{deal}/notes', DealNoteController::class)->name('api.deals.notes');
});
