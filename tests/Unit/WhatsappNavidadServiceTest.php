<?php

namespace Tests\Unit;

use App\Services\WhatsappNavidadService;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class WhatsappNavidadServiceTest extends TestCase
{
    public function test_normalizes_mexican_phone_numbers(): void
    {
        $service = new WhatsappNavidadService();

        $this->assertSame('524431234567', $service->normalizePhone('(443) 123-4567'));
        $this->assertSame('524431234567', $service->normalizePhone('+52 1 443 123 4567'));
        $this->assertNull($service->normalizePhone('1234'));
    }

    public function test_sends_the_configured_template_with_the_person_name(): void
    {
        config([
            'services.whatsapp.graph_version' => 'v27.0',
            'services.whatsapp.phone_number_id' => 'phone-id',
            'services.whatsapp.access_token' => 'secret',
            'services.whatsapp.template_name' => '_felicitacion_navidad_2026',
            'services.whatsapp.template_language' => 'es_MX',
            'services.whatsapp.template_image_url' => 'https://example.com/felicitacion.png',
        ]);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.123']]], 200)]);

        $id = (new WhatsappNavidadService())->send('524431234567', 'Alberto Lucas');

        $this->assertSame('wamid.123', $id);
        Http::assertSent(function ($request) {
            return $request['to'] === '524431234567'
                && $request['template']['name'] === '_felicitacion_navidad_2026'
                && data_get($request->data(), 'template.components.0.type') === 'header'
                && data_get($request->data(), 'template.components.0.parameters.0.image.link') === 'https://example.com/felicitacion.png'
                && data_get($request->data(), 'template.components.1.parameters.0.text') === 'Alberto Lucas';
        });
    }

    public function test_reports_meta_error_code_and_details(): void
    {
        config([
            'services.whatsapp.graph_version' => 'v27.0',
            'services.whatsapp.phone_number_id' => 'phone-id',
            'services.whatsapp.access_token' => 'secret',
            'services.whatsapp.template_name' => '_felicitacion_navidad_2026',
            'services.whatsapp.template_language' => 'es_MX',
            'services.whatsapp.template_image_url' => 'https://example.com/felicitacion.png',
        ]);
        Http::fake(['graph.facebook.com/*' => Http::response([
            'error' => [
                'message' => 'Template name does not exist in the translation',
                'code' => 132001,
                'error_data' => ['details' => 'template name or language does not exist'],
            ],
        ], 400)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('132001');
        $this->expectExceptionMessage('template name or language does not exist');

        (new WhatsappNavidadService())->send('524431234567', 'Alberto Lucas');
    }
}
