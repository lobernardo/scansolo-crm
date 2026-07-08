<?php

namespace App\Http\Controllers\Api;

use App\Enums\GptmakerEventType;
use App\Http\Controllers\Controller;
use App\Services\GptmakerEventService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GptmakerEventController extends Controller
{
    public function __invoke(Request $request, GptmakerEventService $gptmakerEventService): JsonResponse
    {
        $validated = $request->validate([
            'event_type' => ['required', Rule::enum(GptmakerEventType::class)],
            'name' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'company' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|size:2',
            'interest' => 'nullable|string|max:255',
            'service_interest' => 'nullable|string|max:255',
            'message' => 'nullable|string',
            'conversation_summary' => 'nullable|string',
            'source' => 'nullable|string|max:50',
            'channel' => 'nullable|string|max:50',
            'external_conversation_id' => 'nullable|string|max:255',
            'handoff_reason' => 'nullable|string|max:500',
            'proposal_requested' => 'nullable|boolean',
            'technical_details' => 'nullable',
            'deal_title' => 'nullable|string|max:255',
        ]);

        $result = $gptmakerEventService->handle(
            owner: auth()->user(),
            eventType: GptmakerEventType::from($validated['event_type']),
            data: $validated,
        );

        return response()->json($result, 201);
    }
}
