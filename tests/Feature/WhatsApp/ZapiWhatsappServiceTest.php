<?php

use App\Services\Whatsapp\ZapiWhatsappService;
use Illuminate\Support\Facades\Http;

function configureZapi(bool $enabled = true): void
{
    config([
        'services.zapi.enabled' => $enabled,
        'services.zapi.base_url' => 'https://api.z-api.io',
        'services.zapi.instance_id' => 'INSTANCE123',
        'services.zapi.instance_token' => 'TOKEN456',
        'services.zapi.client_token' => 'CLIENT789',
        'services.zapi.timeout' => 15,
    ]);
}

it('does not send when the channel is disabled', function () {
    Http::fake();
    configureZapi(enabled: false);

    $result = ZapiWhatsappService::make()->sendMessage('11999999999', 'Olá!');

    expect($result)->toBeFalse();
    Http::assertNothingSent();
});

it('does not send when configuration is missing', function () {
    Http::fake();
    config([
        'services.zapi.enabled' => true,
        'services.zapi.base_url' => 'https://api.z-api.io',
        'services.zapi.instance_id' => null,
        'services.zapi.instance_token' => null,
    ]);

    $result = ZapiWhatsappService::make()->sendMessage('11999999999', 'Olá!');

    expect($result)->toBeFalse();
    Http::assertNothingSent();
});

it('sends the expected payload when enabled and configured', function () {
    configureZapi();
    Http::fake([
        'api.z-api.io/*' => Http::response(['messageId' => 'abc'], 200),
    ]);

    $result = ZapiWhatsappService::make()->sendMessage('+55 (11) 99999-9999', 'Olá, tudo bem?');

    expect($result)->toBeTrue();

    Http::assertSent(function ($request) {
        return str_contains($request->url(), '/instances/INSTANCE123/token/TOKEN456/send-text')
            && $request['phone'] === '5511999999999'
            && $request['message'] === 'Olá, tudo bem?'
            && $request->hasHeader('Client-Token', 'CLIENT789');
    });
});

it('handles an HTTP error safely without throwing', function () {
    configureZapi();
    Http::fake([
        'api.z-api.io/*' => Http::response(['error' => 'bad'], 500),
    ]);

    $result = ZapiWhatsappService::make()->sendMessage('11999999999', 'Olá!');

    expect($result)->toBeFalse();
});

it('does not send when phone is missing', function () {
    configureZapi();
    Http::fake();

    $result = ZapiWhatsappService::make()->sendMessage(null, 'Olá!');

    expect($result)->toBeFalse();
    Http::assertNothingSent();
});
