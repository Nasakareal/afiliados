<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class WhatsappNavidadService
{
    public function configured(): bool
    {
        return (string) config('services.whatsapp.phone_number_id') !== ''
            && (string) config('services.whatsapp.access_token') !== '';
    }

    public function normalizePhone(?string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value);
        if (strlen($digits) === 13 && substr($digits, 0, 3) === '521') {
            $digits = '52'.substr($digits, 3);
        } elseif (strlen($digits) === 10) {
            $digits = '52'.$digits;
        }

        return strlen($digits) >= 11 && strlen($digits) <= 15 ? $digits : null;
    }

    public function send(string $phone, string $name): string
    {
        if (! $this->configured()) {
            throw new RuntimeException('WhatsApp Cloud API no está configurada.');
        }

        $version = trim((string) config('services.whatsapp.graph_version'), '/');
        $phoneNumberId = config('services.whatsapp.phone_number_id');
        $imageUrl = trim((string) config('services.whatsapp.template_image_url'));
        if ($imageUrl === '') {
            $imageUrl = rtrim((string) config('app.url'), '/')
                .'/images/whatsapp/felicitacion-navidad-2026.png';
        }

        $response = Http::withToken(config('services.whatsapp.access_token'))
            ->acceptJson()
            ->timeout(30)
            ->post("https://graph.facebook.com/{$version}/{$phoneNumberId}/messages", [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $phone,
                'type' => 'template',
                'template' => [
                    'name' => config('services.whatsapp.template_name'),
                    'language' => ['code' => config('services.whatsapp.template_language')],
                    'components' => [
                        [
                            'type' => 'header',
                            'parameters' => [[
                                'type' => 'image',
                                'image' => ['link' => $imageUrl],
                            ]],
                        ],
                        [
                            'type' => 'body',
                            'parameters' => [[
                                'type' => 'text',
                                'text' => trim($name) !== '' ? trim($name) : 'Amiga, amigo',
                            ]],
                        ],
                    ],
                ],
            ]);

        if (! $response->successful()) {
            $error = (array) data_get($response->json(), 'error', []);
            $parts = [
                (string) ($error['message'] ?? 'Error HTTP '.$response->status()),
            ];

            if (isset($error['code'])) {
                $parts[] = 'código '.(string) $error['code'];
            }
            if (isset($error['error_subcode'])) {
                $parts[] = 'subcódigo '.(string) $error['error_subcode'];
            }

            $detail = data_get($error, 'error_data.details')
                ?: ($error['error_user_msg'] ?? null);
            if ($detail) {
                $parts[] = (string) $detail;
            }

            throw new RuntimeException(implode(' · ', array_unique($parts)));
        }

        $messageId = data_get($response->json(), 'messages.0.id');
        if (! $messageId) {
            throw new RuntimeException('Meta no devolvió el identificador del mensaje.');
        }

        return (string) $messageId;
    }
}
