<?php

namespace Tests\Feature;

use App\Jobs\EnviarFelicitacionNavidadWhatsapp;
use App\Jobs\PrepararEnvioNavidadWhatsapp;
use App\Models\WhatsappNavidadEnvio;
use App\Services\WhatsappNavidadService;
use App\Models\User;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WhatsappNavidadModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_a_deduplicated_batch_for_validated_affiliates(): void
    {
        Queue::fake();
        $this->seed(PermissionsSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        config([
            'services.whatsapp.phone_number_id' => 'phone-id',
            'services.whatsapp.access_token' => 'secret',
        ]);

        $this->affiliate($admin->id, 'María', '4431234567', 'validado', 17, 8);
        $this->affiliate($admin->id, 'Duplicada', '+52 443 123 4567', 'validado', 17, 8);
        $this->affiliate($admin->id, 'No afiliada', '4439999999', 'descartado', 18, 10);
        $this->affiliate($admin->id, 'Fuera de Morelia', '4521234567', 'validado', 5, 7, 'Uruapan', '102');

        $this->actingAs($admin)->post(route('settings.whatsapp_navidad.store'), [
            'audiencia' => 'convencidos',
            'confirmar' => '1',
        ])->assertRedirect(route('settings.whatsapp_navidad.index'));

        $this->assertDatabaseHas('whatsapp_navidad_envios', [
            'audiencia' => 'convencidos',
            'estatus' => 'preparando',
            'total' => 0,
        ]);
        Queue::assertPushed(PrepararEnvioNavidadWhatsapp::class, 1);

        $envio = WhatsappNavidadEnvio::where('audiencia', 'convencidos')->firstOrFail();
        (new PrepararEnvioNavidadWhatsapp($envio->id))->handle(new WhatsappNavidadService());

        $this->assertDatabaseHas('whatsapp_navidad_envios', [
            'id' => $envio->id,
            'audiencia' => 'convencidos',
            'total' => 1,
        ]);
        $this->assertDatabaseHas('whatsapp_navidad_destinatarios', ['nombre' => 'María', 'telefono' => '524431234567']);
        $this->assertDatabaseMissing('whatsapp_navidad_destinatarios', ['nombre' => 'Fuera de Morelia']);
        Queue::assertPushed(EnviarFelicitacionNavidadWhatsapp::class, 1);
    }

    public function test_manual_batch_requires_confirmation_and_accepts_name_number_lines(): void
    {
        Queue::fake();
        $this->seed(PermissionsSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        config([
            'services.whatsapp.phone_number_id' => 'phone-id',
            'services.whatsapp.access_token' => 'secret',
        ]);

        $this->actingAs($admin)->post(route('settings.whatsapp_navidad.store'), [
            'audiencia' => 'manual',
            'numeros_manuales' => "Ana Pérez, 4431112233\n4432223344",
        ])->assertSessionHasErrors('confirmar');

        $this->actingAs($admin)->post(route('settings.whatsapp_navidad.store'), [
            'audiencia' => 'manual',
            'numeros_manuales' => "Ana Pérez, 4431112233\n4432223344",
            'confirmar' => '1',
        ])->assertRedirect(route('settings.whatsapp_navidad.index'));

        $this->assertDatabaseHas('whatsapp_navidad_envios', ['audiencia' => 'manual', 'total' => 2]);
        $this->assertDatabaseHas('whatsapp_navidad_destinatarios', ['nombre' => 'Ana Pérez', 'telefono' => '524431112233']);
        $this->assertDatabaseHas('whatsapp_navidad_destinatarios', ['nombre' => 'Amiga, amigo', 'telefono' => '524432223344']);
    }

    private function affiliate(
        int $userId,
        string $name,
        string $phone,
        string $status,
        int $local,
        int $federal,
        string $municipio = 'Morelia',
        string $cveMun = '053'
    ): void
    {
        DB::table('afiliados')->insert([
            'capturista_id' => $userId,
            'nombre' => $name,
            'telefono' => $phone,
            'municipio' => $municipio,
            'cve_mun' => $cveMun,
            'distrito_local' => $local,
            'distrito_federal' => $federal,
            'estatus' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
