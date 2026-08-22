<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Legacy channel. Not part of the target architecture (GPT Maker + Z-API is the active
    // conversational channel). Disabled by default; only enable during a transition, in which
    // case the webhook stays fail-closed with a mandatory x-webhook-secret.
    'evolution_api' => [
        'enabled' => env('EVOLUTION_ENABLED', false),
        'base_url' => env('EVOLUTION_API_URL'),
        'api_key' => env('EVOLUTION_API_KEY'),
        'instance' => env('EVOLUTION_INSTANCE'),
        'webhook_url' => env('EVOLUTION_API_WEBHOOK_URL'),
        'webhook_secret' => env('EVOLUTION_API_WEBHOOK_SECRET'),
    ],

        // Make.com integration. The CRM fires a webhook to trigger automated scenarios.
    // Currently: CRM_Agente_Proposta (scenario 6019491) — fired on request_proposal events.
    'make' => [
        'proposal_webhook_url' => env('MAKE_PROPOSAL_WEBHOOK_URL'),
    ],

// Target conversational channel. CRM calls GPT Maker (which sends via Z-API). Scaffold only
    // for now — outbound follow-up integration lands in a later phase.
    'gptmaker' => [
        'base_url' => env('GPTMAKER_BASE_URL'),
        'api_key' => env('GPTMAKER_API_KEY'),
        'webhook_secret' => env('GPTMAKER_WEBHOOK_SECRET'),
        'timeout' => (int) env('GPTMAKER_TIMEOUT', 15),
    ],

    // V0 WhatsApp outbound channel. The CRM sends messages (e.g. proposal follow-ups) through
    // Z-API. Disabled by default; fails safely (no send) when disabled or not fully configured.
    'zapi' => [
        'enabled' => env('ZAPI_ENABLED', false),
        'base_url' => env('ZAPI_BASE_URL', 'https://api.z-api.io'),
        'instance_id' => env('ZAPI_INSTANCE_ID'),
        'instance_token' => env('ZAPI_INSTANCE_TOKEN'),
        'client_token' => env('ZAPI_CLIENT_TOKEN'),
        'timeout' => (int) env('ZAPI_TIMEOUT', 15),
    ],

];
