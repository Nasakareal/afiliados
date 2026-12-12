@extends('layouts.app')

@section('title', 'Felicitación navideña por WhatsApp')

@push('styles')
<style>
  .wa-hero{background:linear-gradient(135deg,#075e54,#25d366);color:#fff;border:0}
  .preview-message{background:#e7ffdb;border-radius:12px;padding:1rem;white-space:pre-line;box-shadow:0 1px 2px rgba(0,0,0,.12)}
  .audience-option:has(input:checked){border-color:#198754!important;background:#f0fff5}
</style>
@endpush

@section('content')
<div class="container-xl pb-5">
  <div class="card wa-hero shadow-sm mb-4">
    <div class="card-body p-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
      <div><h1 class="h3 mb-1"><i class="fa-brands fa-whatsapp me-2"></i>Felicitación navideña 2026</h1><p class="mb-0 opacity-75">Plantilla <strong>{{ config('services.whatsapp.template_name') }}</strong> · {{ config('services.whatsapp.template_language') }}</p></div>
      <span class="badge {{ $configured ? 'bg-light text-success' : 'bg-warning text-dark' }} fs-6">{{ $configured ? 'API configurada' : 'Falta configurar API' }}</span>
    </div>
  </div>

  @if(!$configured)
    <div class="alert alert-warning"><strong>Envío deshabilitado.</strong> Agrega <code>WHATSAPP_PHONE_NUMBER_ID</code> y <code>WHATSAPP_ACCESS_TOKEN</code> en producción.</div>
  @endif
  @if($queueConnection === 'sync')
    <div class="alert alert-warning"><i class="fa-solid fa-triangle-exclamation me-1"></i>La cola está en <code>sync</code>. Para envíos masivos usa <code>QUEUE_CONNECTION=database</code> y un worker permanente.</div>
  @endif
  @if($templateStatus === 'APPROVED')
    <div class="alert alert-success"><i class="fa-solid fa-circle-check me-1"></i>Plantilla aprobada y activa en Meta. Si un envío falla, consulta el detalle técnico en el historial.</div>
  @else
    <div class="alert alert-warning"><i class="fa-solid fa-triangle-exclamation me-1"></i>Estado configurado de la plantilla: <strong>{{ $templateStatus }}</strong>. Los envíos requieren el estado <strong>APPROVED</strong>.</div>
  @endif
  <div class="alert alert-info"><i class="fa-solid fa-location-dot me-1"></i>Los envíos desde la base de afiliados están limitados al <strong>municipio de Morelia (053)</strong>. La captura manual no puede validar municipio.</div>

  @if($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
  @endif

  <div class="row g-4">
    <div class="col-lg-7">
      <div class="card shadow-sm">
        <div class="card-header bg-white"><h2 class="h5 mb-0">Nuevo envío</h2></div>
        <div class="card-body">
          <form method="POST" action="{{ route('settings.whatsapp_navidad.store') }}" id="sendForm">
            @csrf
            <fieldset {{ !$configured ? 'disabled' : '' }}>
              <label class="form-label fw-semibold">Destinatarios</label>
              <div class="row g-2 mb-3">
                <div class="col-md-6"><label class="audience-option border rounded p-3 d-block h-100"><input class="form-check-input me-2 audience" type="radio" name="audiencia" value="todos" {{ old('audiencia','convencidos')==='todos'?'checked':'' }}><strong>Morelia: todos con teléfono</strong><small class="d-block text-muted ms-4">{{ number_format($totalConTelefono) }} registros</small></label></div>
                <div class="col-md-6"><label class="audience-option border rounded p-3 d-block h-100"><input class="form-check-input me-2 audience" type="radio" name="audiencia" value="convencidos" {{ old('audiencia','convencidos')==='convencidos'?'checked':'' }}><strong>Morelia: afiliados / convencidos</strong><small class="d-block text-muted ms-4">{{ number_format($totalConvencidos) }} validados</small></label></div>
                <div class="col-md-6"><label class="audience-option border rounded p-3 d-block h-100"><input class="form-check-input me-2 audience" type="radio" name="audiencia" value="distrito_local" {{ old('audiencia')==='distrito_local'?'checked':'' }}><strong>Distrito local</strong></label></div>
                <div class="col-md-6"><label class="audience-option border rounded p-3 d-block h-100"><input class="form-check-input me-2 audience" type="radio" name="audiencia" value="distrito_federal" {{ old('audiencia')==='distrito_federal'?'checked':'' }}><strong>Distrito federal</strong></label></div>
                <div class="col-12"><label class="audience-option border rounded p-3 d-block"><input class="form-check-input me-2 audience" type="radio" name="audiencia" value="manual" {{ old('audiencia')==='manual'?'checked':'' }}><strong>Captura manual de números</strong></label></div>
              </div>

              <div id="localBox" class="mb-3 d-none"><label class="form-label" for="distrito_local">Distrito local</label><select class="form-select" id="distrito_local" name="distrito_local"><option value="">Selecciona…</option>@foreach($distritosLocales as $d)<option value="{{ $d }}" {{ (string)old('distrito_local')===(string)$d?'selected':'' }}>Distrito local {{ $d }}</option>@endforeach</select></div>
              <div id="federalBox" class="mb-3 d-none"><label class="form-label" for="distrito_federal">Distrito federal</label><select class="form-select" id="distrito_federal" name="distrito_federal"><option value="">Selecciona…</option>@foreach($distritosFederales as $d)<option value="{{ $d }}" {{ (string)old('distrito_federal')===(string)$d?'selected':'' }}>Distrito federal {{ $d }}</option>@endforeach</select></div>
              <div id="manualBox" class="mb-3 d-none"><label class="form-label" for="numeros_manuales">Nombre y número, uno por línea</label><textarea class="form-control" rows="7" id="numeros_manuales" name="numeros_manuales" placeholder="María López, 4431234567&#10;Juan Pérez, 52 443 987 6543&#10;4431112233">{{ old('numeros_manuales') }}</textarea><div class="form-text">También acepta solo el número. México (+52) se agrega automáticamente a números de 10 dígitos.</div></div>

              <div class="form-check p-3 border rounded bg-light mb-3"><input class="form-check-input ms-0 me-2" type="checkbox" value="1" id="confirmar" name="confirmar"><label class="form-check-label" for="confirmar">Confirmo que estas personas autorizaron recibir mensajes y deseo iniciar el envío.</label></div>
              <button class="btn btn-success btn-lg w-100" type="submit"><i class="fa-brands fa-whatsapp me-2"></i>Crear envío</button>
            </fieldset>
          </form>
        </div>
      </div>
    </div>

    <div class="col-lg-5">
      <div class="card shadow-sm sticky-lg-top" style="top:90px"><div class="card-header bg-white"><h2 class="h5 mb-0">Vista previa</h2></div><div class="card-body" style="background:#efeae2"><div class="preview-message">🎄✨ <strong>¡Feliz Navidad, <span id="previewName">Alberto Lucas</span>!</strong> ✨🎄

En esta época tan especial quiero hacerte llegar un abrazo con mucho cariño y desearte, a ti y a tu familia, una Navidad llena de salud, paz, amor y esperanza.

Que estas fiestas nos llenen de alegría, fortalezcan la unión familiar y nos recuerden que siempre hay motivos para celebrar y agradecer.

¡Te deseo una Navidad llena de bendiciones y un próspero Año Nuevo! ❤️
<small>Con Cariño, Gladyz Butanda</small></div></div></div>
    </div>
  </div>

  <div class="card shadow-sm mt-4">
    <div class="card-header bg-white"><h2 class="h5 mb-0">Historial de envíos</h2></div>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>Lote</th><th>Fecha</th><th>Audiencia</th><th>Progreso</th><th>Estado</th><th>Detalle</th><th>Creado por</th></tr></thead><tbody>
      @forelse($envios as $envio)
      @php($ultimoError = optional($ultimosErrores->get($envio->id))->error)
      <tr><td>#{{ $envio->id }}</td><td>{{ $envio->created_at->format('d/m/Y H:i') }}</td><td>{{ ucfirst(str_replace('_',' ',$envio->audiencia)) }} @if($envio->filtro)<small class="d-block text-muted">{{ $envio->filtro }}</small>@endif</td><td>{{ $envio->enviados }} enviados · {{ $envio->fallidos }} fallidos / {{ $envio->total }}</td><td><span class="badge {{ $envio->fallidos ? 'bg-warning text-dark' : ($envio->estatus==='completado' ? 'bg-success' : 'bg-secondary') }}">{{ str_replace('_',' ',$envio->estatus) }}</span></td><td style="min-width:260px">@if($ultimoError)<span class="small text-danger" title="{{ $ultimoError }}">{{ \Illuminate\Support\Str::limit($ultimoError, 180) }}</span>@else<span class="text-muted">—</span>@endif</td><td>{{ optional($envio->creador)->name ?? '—' }}</td></tr>
      @empty<tr><td colspan="7" class="text-center text-muted py-4">Todavía no hay envíos.</td></tr>@endforelse
    </tbody></table></div>
    @if($envios->hasPages())<div class="card-footer">{{ $envios->links() }}</div>@endif
  </div>
</div>
@endsection

@push('scripts')
<script>
  const boxes={distrito_local:document.getElementById('localBox'),distrito_federal:document.getElementById('federalBox'),manual:document.getElementById('manualBox')};
  function toggleAudience(){const value=document.querySelector('.audience:checked')?.value;Object.entries(boxes).forEach(([key,box])=>box.classList.toggle('d-none',key!==value));}
  document.querySelectorAll('.audience').forEach(input=>input.addEventListener('change',toggleAudience));toggleAudience();
  document.getElementById('sendForm')?.addEventListener('submit',event=>{if(!confirm('¿Iniciar este envío de WhatsApp? Esta acción genera mensajes reales y puede tener costo.'))event.preventDefault();});
</script>
@endpush
