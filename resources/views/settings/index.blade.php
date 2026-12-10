@extends('layouts.app')

@section('title', 'Settings')

@section('content')
<div class="container-xl">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <div>
      <h1 class="h3 mb-1">Settings</h1>
      <p class="text-muted mb-0">Administración y herramientas del sistema.</p>
    </div>
  </div>

  <div class="row g-3">
    @can('whatsapp_navidad.ver')
    <div class="col-md-6 col-xl-4">
      <a href="{{ route('settings.whatsapp_navidad.index') }}" class="card h-100 text-decoration-none text-dark shadow-sm">
        <div class="card-body">
          <div class="d-flex align-items-center gap-3">
            <span class="rounded-circle bg-success text-white p-3"><i class="fa-brands fa-whatsapp fa-xl"></i></span>
            <div><h2 class="h5 mb-1">Felicitación navideña</h2><p class="text-muted mb-0">Envíos por plantilla de WhatsApp y seguimiento por lote.</p></div>
          </div>
        </div>
      </a>
    </div>
    @endcan
    @can('usuarios.ver')
    <div class="col-md-6 col-xl-4">
      <a href="{{ route('settings.usuarios.index') }}" class="card h-100 text-decoration-none text-dark shadow-sm"><div class="card-body"><h2 class="h5"><i class="fa-solid fa-users me-2"></i>Usuarios</h2><p class="text-muted mb-0">Cuentas y accesos.</p></div></a>
    </div>
    @endcan
    @can('roles.ver')
    <div class="col-md-6 col-xl-4">
      <a href="{{ route('settings.roles.index') }}" class="card h-100 text-decoration-none text-dark shadow-sm"><div class="card-body"><h2 class="h5"><i class="fa-solid fa-user-shield me-2"></i>Roles</h2><p class="text-muted mb-0">Permisos por perfil.</p></div></a>
    </div>
    @endcan
  </div>
</div>
@endsection
