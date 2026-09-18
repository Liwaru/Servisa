<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class MidtransGateway
{
    public function ready(): bool
    {
        return ! config('midtrans.is_production') && filled(config('midtrans.server_key')) && filled(config('midtrans.client_key'));
    }

    public function requireSandbox(): void
    {
        abort_unless($this->ready(), 503, 'Midtrans Sandbox belum dikonfigurasi. Hubungi pengelola.');
    }

    public function create(array $payload): array
    {
        $this->requireSandbox();
        try {
            $response = Http::withBasicAuth(config('midtrans.server_key'), '')->acceptJson()->connectTimeout(5)->timeout(20)
                ->withOptions(['allow_redirects' => false])->post('https://app.sandbox.midtrans.com/snap/v1/transactions', $payload);
        } catch (\Throwable) {
            return ['state' => 'unknown'];
        }
        if ($response->successful() && is_string($response->json('token')) && $response->json('token') !== '') {
            return ['state' => 'ready', 'token' => $response->json('token')];
        }

        // Timeout/server errors and duplicate-order ambiguity cannot authorize a new charge.
        return ['state' => in_array($response->status(), [401, 403, 422]) ? 'rejected' : 'unknown'];
    }

    public function status(string $order): ?array
    {
        $this->requireSandbox();
        try {
            $response = Http::withBasicAuth(config('midtrans.server_key'), '')->acceptJson()->connectTimeout(5)->timeout(15)
                ->withOptions(['allow_redirects' => false])->get('https://api.sandbox.midtrans.com/v2/'.rawurlencode($order).'/status');
        } catch (\Throwable) {
            abort(502, 'Status Midtrans belum dapat diperiksa. Silakan coba lagi.');
        }
        // Snap has no Core API status until a method is selected. Never mark this failed.
        if ($response->status() === 404 || $response->json('status_code') === '404') {
            return null;
        }
        abort_unless($response->successful() && is_array($response->json()), 502, 'Midtrans belum dapat mengonfirmasi status.');

        return $response->json();
    }
}
