<?php

namespace App\Services\Whatsapp;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ZapiWhatsappService
{
    public function __construct(
        private readonly bool $enabled,
        private readonly ?string $baseUrl,
        private readonly ?string $instanceId,
        private readonly ?string $instanceToken,
        private readonly ?string $clientToken,
        private readonly int $timeout,
    ) {}

    public static function make(): self
    {
        return new self(
            enabled: (bool) config('services.zapi.enabled', false),
            baseUrl: config('services.zapi.base_url'),
            instanceId: config('services.zapi.instance_id'),
            instanceToken: config('services.zapi.instance_token'),
            clientToken: config('services.zapi.client_token'),
            timeout: (int) config('services.zapi.timeout', 15),
        );
    }

    public function isConfigured(): bool
    {
        return filled($this->baseUrl)
            && filled($this->instanceId)
            && filled($this->instanceToken);
    }

    public function isEnabled(): bool
    {
        return $this->enabled && $this->isConfigured();
    }

    /**
     * Sends a WhatsApp text message through Z-API.
     *
     * Returns false (without throwing) when the channel is disabled, not
     * configured, the phone is missing, or the remote call fails — so callers
     * such as the scheduler never crash because of the outbound channel.
     */
    public function sendMessage(?string $phone, string $message): bool
    {
        if (! $this->isEnabled()) {
            Log::info('Z-API outbound skipped: channel disabled or not configured.');

            return false;
        }

        $sanitizedPhone = $this->sanitizePhone($phone);

        if ($sanitizedPhone === '') {
            Log::warning('Z-API outbound skipped: missing phone number.');

            return false;
        }

        try {
            $response = $this->client()->post(
                sprintf('/instances/%s/token/%s/send-text', $this->instanceId, $this->instanceToken),
                [
                    'phone' => $sanitizedPhone,
                    'message' => $message,
                ],
            );

            if ($response->failed()) {
                Log::error('Z-API outbound failed', ['status' => $response->status()]);

                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::error('Z-API outbound exception: '.$e->getMessage());

            return false;
        }
    }

    private function client(): PendingRequest
    {
        $client = Http::baseUrl(rtrim((string) $this->baseUrl, '/'))
            ->timeout($this->timeout)
            ->acceptJson()
            ->asJson();

        if (filled($this->clientToken)) {
            $client = $client->withHeaders(['Client-Token' => $this->clientToken]);
        }

        return $client;
    }

    private function sanitizePhone(?string $phone): string
    {
        return preg_replace('/\D/', '', (string) $phone) ?? '';
    }
}
