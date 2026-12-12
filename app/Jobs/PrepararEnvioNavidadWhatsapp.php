<?php

namespace App\Jobs;

use App\Models\Afiliado;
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

class PrepararEnvioNavidadWhatsapp implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const CHUNK_SIZE = 500;

    public $tries = 3;
    public $timeout = 90;
    public $backoff = [30, 120];

    private int $envioId;
    private int $afterAfiliadoId;
    private ?int $distritoLocal;
    private ?int $distritoFederal;

    public function __construct(
        int $envioId,
        int $afterAfiliadoId = 0,
        ?int $distritoLocal = null,
        ?int $distritoFederal = null
    ) {
        $this->envioId = $envioId;
        $this->afterAfiliadoId = $afterAfiliadoId;
        $this->distritoLocal = $distritoLocal;
        $this->distritoFederal = $distritoFederal;
        $this->onQueue('whatsapp');
    }

    public function handle(WhatsappNavidadService $service): void
    {
        $envio = WhatsappNavidadEnvio::find($this->envioId);
        if (! $envio || $envio->estatus !== 'preparando') {
            return;
        }

        $query = Afiliado::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->municipioMorelia()
            ->where('id', '>', $this->afterAfiliadoId)
            ->whereNotNull('telefono')
            ->where('telefono', '<>', '');

        if ($envio->audiencia === 'convencidos') {
            $query->where('estatus', 'validado');
        } elseif ($envio->audiencia === 'distrito_local') {
            $query->where('distrito_local', $this->distritoLocal);
        } elseif ($envio->audiencia === 'distrito_federal') {
            $query->where('distrito_federal', $this->distritoFederal);
        }

        $afiliados = $query
            ->select('id', 'nombre', 'apellido_paterno', 'apellido_materno', 'telefono')
            ->orderBy('id')
            ->limit(self::CHUNK_SIZE)
            ->get();

        $now = now();
        $rows = $afiliados->map(function (Afiliado $afiliado) use ($service, $now) {
            $telefono = $service->normalizePhone($afiliado->telefono);
            if (! $telefono) {
                return null;
            }

            return [
                'envio_id' => $this->envioId,
                'afiliado_id' => $afiliado->id,
                'nombre' => trim(implode(' ', array_filter([
                    $afiliado->nombre,
                    $afiliado->apellido_paterno,
                    $afiliado->apellido_materno,
                ]))),
                'telefono' => $telefono,
                'estatus' => 'pendiente',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        })->filter()->unique('telefono')->values();

        $hasMore = $afiliados->count() === self::CHUNK_SIZE;
        $nextAfiliadoId = $afiliados->isEmpty()
            ? $this->afterAfiliadoId
            : (int) $afiliados->last()->id;

        DB::transaction(function () use ($rows, $afiliados, $hasMore, $nextAfiliadoId): void {
            $envio = WhatsappNavidadEnvio::lockForUpdate()->find($this->envioId);
            if (! $envio || $envio->estatus !== 'preparando') {
                return;
            }

            $inserted = $rows->isEmpty()
                ? 0
                : WhatsappNavidadDestinatario::insertOrIgnore($rows->all());

            if ($inserted > 0) {
                $envio->increment('total', $inserted);
            }

            $afiliadoIds = $afiliados->pluck('id');
            if ($afiliadoIds->isNotEmpty()) {
                $destinatarioIds = WhatsappNavidadDestinatario::query()
                    ->where('envio_id', $this->envioId)
                    ->whereIn('afiliado_id', $afiliadoIds)
                    ->where('estatus', 'pendiente')
                    ->lockForUpdate()
                    ->pluck('id');

                if ($destinatarioIds->isNotEmpty()) {
                    WhatsappNavidadDestinatario::whereIn('id', $destinatarioIds)
                        ->update(['estatus' => 'en_cola', 'updated_at' => now()]);

                    $destinatarioIds->each(fn ($id) =>
                        EnviarFelicitacionNavidadWhatsapp::dispatch((int) $id)
                    );
                }
            }

            if ($hasMore) {
                self::dispatch(
                    $this->envioId,
                    $nextAfiliadoId,
                    $this->distritoLocal,
                    $this->distritoFederal
                );

                return;
            }

            $envio->refresh();
            $processed = $envio->enviados + $envio->fallidos;
            if ($envio->total === 0 || $processed >= $envio->total) {
                $envio->update([
                    'estatus' => $envio->fallidos > 0 ? 'completado_con_errores' : 'completado',
                    'finalizado_en' => now(),
                ]);
            } else {
                $envio->update(['estatus' => 'en_cola']);
            }
        });
    }

    public function failed(Throwable $exception): void
    {
        WhatsappNavidadEnvio::where('id', $this->envioId)
            ->where('estatus', 'preparando')
            ->update([
                'estatus' => 'fallo_preparacion',
                'finalizado_en' => now(),
            ]);
    }
}
