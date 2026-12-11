<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Jobs\EnviarFelicitacionNavidadWhatsapp;
use App\Models\Afiliado;
use App\Models\WhatsappNavidadDestinatario;
use App\Models\WhatsappNavidadEnvio;
use App\Services\WhatsappNavidadService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WhatsappNavidadController extends Controller
{
    public function index(WhatsappNavidadService $service)
    {
        $base = Afiliado::withoutGlobalScopes()->whereNotNull('telefono')->where('telefono', '<>', '');
        $envios = WhatsappNavidadEnvio::with('creador')->latest()->paginate(15);
        $ultimosErrores = WhatsappNavidadDestinatario::query()
            ->whereIn('envio_id', $envios->getCollection()->pluck('id'))
            ->whereNotNull('error')
            ->latest('id')
            ->get(['envio_id', 'error'])
            ->unique('envio_id')
            ->keyBy('envio_id');

        return view('settings.whatsapp_navidad.index', [
            'configured' => $service->configured(),
            'queueConnection' => config('queue.default'),
            'templateStatus' => strtoupper((string) config('services.whatsapp.template_status', 'APPROVED')),
            'totalConTelefono' => (clone $base)->count(),
            'totalConvencidos' => (clone $base)->where('estatus', 'validado')->count(),
            'distritosLocales' => (clone $base)->whereNotNull('distrito_local')->distinct()->orderBy('distrito_local')->pluck('distrito_local'),
            'distritosFederales' => (clone $base)->whereNotNull('distrito_federal')->distinct()->orderBy('distrito_federal')->pluck('distrito_federal'),
            'envios' => $envios,
            'ultimosErrores' => $ultimosErrores,
        ]);
    }

    public function store(Request $request, WhatsappNavidadService $service)
    {
        $data = $request->validate([
            'audiencia' => ['required', Rule::in(['todos', 'convencidos', 'distrito_local', 'distrito_federal', 'manual'])],
            'distrito_local' => ['nullable', 'integer', 'min:1'],
            'distrito_federal' => ['nullable', 'integer', 'min:1'],
            'numeros_manuales' => ['nullable', 'string', 'max:100000'],
            'confirmar' => ['accepted'],
        ], [
            'confirmar.accepted' => 'Confirma que deseas iniciar este envío.',
        ]);

        if (! $service->configured()) {
            return back()->withInput()->with('error', 'Configura las credenciales de WhatsApp Cloud API antes de enviar.');
        }

        if ($data['audiencia'] === 'distrito_local' && ! $request->filled('distrito_local')) {
            return back()->withInput()->withErrors(['distrito_local' => 'Selecciona un distrito local.']);
        }
        if ($data['audiencia'] === 'distrito_federal' && ! $request->filled('distrito_federal')) {
            return back()->withInput()->withErrors(['distrito_federal' => 'Selecciona un distrito federal.']);
        }

        $recipients = $data['audiencia'] === 'manual'
            ? $this->manualRecipients((string) ($data['numeros_manuales'] ?? ''), $service)
            : $this->databaseRecipients($data, $service);

        if ($recipients->isEmpty()) {
            return back()->withInput()->withErrors(['audiencia' => 'No se encontraron números válidos para esta selección.']);
        }

        $filter = $data['audiencia'] === 'distrito_local'
            ? 'Distrito local '.$data['distrito_local']
            : ($data['audiencia'] === 'distrito_federal' ? 'Distrito federal '.$data['distrito_federal'] : null);

        $envio = DB::transaction(function () use ($request, $data, $filter, $recipients) {
            $envio = WhatsappNavidadEnvio::create([
                'creado_por' => $request->user()->id,
                'audiencia' => $data['audiencia'],
                'filtro' => $filter,
                'plantilla' => config('services.whatsapp.template_name'),
                'idioma' => config('services.whatsapp.template_language'),
                'estatus' => 'en_cola',
                'total' => $recipients->count(),
                'iniciado_en' => now(),
            ]);

            foreach ($recipients->chunk(500) as $chunk) {
                WhatsappNavidadDestinatario::insert($chunk->map(function ($recipient) use ($envio) {
                    return [
                        'envio_id' => $envio->id,
                        'afiliado_id' => $recipient['afiliado_id'],
                        'nombre' => $recipient['nombre'],
                        'telefono' => $recipient['telefono'],
                        'estatus' => 'pendiente',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                })->all());
            }

            return $envio;
        });

        WhatsappNavidadDestinatario::where('envio_id', $envio->id)
            ->select('id')
            ->chunkById(500, function ($destinatarios): void {
                $destinatarios->each(fn ($destinatario) => EnviarFelicitacionNavidadWhatsapp::dispatch((int) $destinatario->id));
            });

        return redirect()->route('settings.whatsapp_navidad.index')
            ->with('success', "Envío #{$envio->id} creado con {$envio->total} destinatarios.");
    }

    private function databaseRecipients(array $data, WhatsappNavidadService $service): Collection
    {
        $query = Afiliado::withoutGlobalScopes()->whereNotNull('telefono')->where('telefono', '<>', '');
        if ($data['audiencia'] === 'convencidos') {
            $query->where('estatus', 'validado');
        } elseif ($data['audiencia'] === 'distrito_local') {
            $query->where('distrito_local', $data['distrito_local']);
        } elseif ($data['audiencia'] === 'distrito_federal') {
            $query->where('distrito_federal', $data['distrito_federal']);
        }

        return $query->select('id', 'nombre', 'apellido_paterno', 'apellido_materno', 'telefono')
            ->orderBy('id')->get()->map(function (Afiliado $afiliado) use ($service) {
                return [
                    'afiliado_id' => $afiliado->id,
                    'nombre' => trim(implode(' ', array_filter([$afiliado->nombre, $afiliado->apellido_paterno, $afiliado->apellido_materno]))),
                    'telefono' => $service->normalizePhone($afiliado->telefono),
                ];
            })->filter(fn ($row) => $row['telefono'])->unique('telefono')->values();
    }

    private function manualRecipients(string $input, WhatsappNavidadService $service): Collection
    {
        return collect(preg_split('/\r\n|\r|\n/', $input))->map(function ($line) use ($service) {
            $line = trim($line);
            if ($line === '') {
                return null;
            }
            $parts = preg_split('/[,;|\t]/', $line);
            $rawPhone = trim((string) array_pop($parts));
            $phone = $service->normalizePhone($rawPhone);
            if (! $phone && count($parts)) {
                array_unshift($parts, $rawPhone);
                $rawPhone = trim((string) array_shift($parts));
                $phone = $service->normalizePhone($rawPhone);
            }
            if (! $phone) {
                return null;
            }

            return [
                'afiliado_id' => null,
                'nombre' => trim(implode(' ', $parts)) ?: 'Amiga, amigo',
                'telefono' => $phone,
            ];
        })->filter()->unique('telefono')->values();
    }
}
