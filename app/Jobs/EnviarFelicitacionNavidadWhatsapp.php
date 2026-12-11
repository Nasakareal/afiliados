<?php

namespace App\Jobs;

use App\Models\WhatsappNavidadDestinatario;
use App\Models\WhatsappNavidadEnvio;
use App\Services\WhatsappNavidadService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class EnviarFelicitacionNavidadWhatsapp implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $timeout = 60;
    public $backoff = [30, 120];

    private int $destinatarioId;

    public function __construct(int $destinatarioId)
    {
        $this->destinatarioId = $destinatarioId;
        $this->onQueue('whatsapp');
    }

    public function handle(WhatsappNavidadService $service): void
    {
        $destinatario = WhatsappNavidadDestinatario::find($this->destinatarioId);
        if (! $destinatario || in_array($destinatario->estatus, ['enviado', 'fallido'], true)) {
            return;
        }

        $messageId = $service->send($destinatario->telefono, $destinatario->nombre);

        DB::transaction(function () use ($messageId): void {
            $destinatario = WhatsappNavidadDestinatario::lockForUpdate()->find($this->destinatarioId);
            if (! $destinatario || $destinatario->estatus === 'enviado') {
                return;
            }

            $destinatario->update([
                'estatus' => 'enviado',
                'meta_message_id' => $messageId,
                'error' => null,
                'enviado_en' => now(),
            ]);
            $this->advanceBatch($destinatario->envio_id, true);
        });
    }

    public function failed(Throwable $exception): void
    {
        DB::transaction(function () use ($exception): void {
            $destinatario = WhatsappNavidadDestinatario::lockForUpdate()->find($this->destinatarioId);
            if (! $destinatario || in_array($destinatario->estatus, ['enviado', 'fallido'], true)) {
                return;
            }

            $destinatario->update([
                'estatus' => 'fallido',
                'error' => mb_substr($exception->getMessage(), 0, 2000),
            ]);
            $this->advanceBatch($destinatario->envio_id, false);
        });
    }

    private function advanceBatch(int $envioId, bool $sent): void
    {
        $envio = WhatsappNavidadEnvio::lockForUpdate()->find($envioId);
        if (! $envio) {
            return;
        }

        $sent ? $envio->increment('enviados') : $envio->increment('fallidos');
        $envio->refresh();
        if ($envio->estatus !== 'preparando'
            && ($envio->enviados + $envio->fallidos) >= $envio->total) {
            $envio->update([
                'estatus' => $envio->fallidos > 0 ? 'completado_con_errores' : 'completado',
                'finalizado_en' => now(),
            ]);
        }
    }
}
