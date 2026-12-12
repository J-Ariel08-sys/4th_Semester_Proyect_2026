@php
    $navIcons = [
        'Usuarios y permisos' => 'fas fa-users-cog',
        'Seguridad' => 'fas fa-shield-alt',
        'Configuración' => 'fas fa-sliders-h',
        'Registro' => 'fas fa-hospital-user',
        'Rotes' => 'fas fa-exchange-alt',
        'Postulaciones' => 'fas fa-clipboard-list',
        'Escenarios' => 'fas fa-chart-line',
        'Guardias y tutores' => 'fas fa-calendar-check',
        'Mis guardias' => 'fas fa-calendar-check',
        'Seguimiento' => 'fas fa-stethoscope',
        'Mis internos' => 'fas fa-user-md',
        'Mis rotes y solicitudes' => 'fas fa-stethoscope',
        'Reportes' => 'fas fa-file-medical-alt',
        'Mis reportes' => 'fas fa-file-medical-alt',
        'Mi libreta' => 'fas fa-book-medical',
    ];
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script src="{{ asset('theme.js') }}"></script>
    <title>{{ $title ?? 'Panel' }} · SICLIN</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@3.2/dist/css/adminlte.min.css" crossorigin="anonymous">
    @if(file_exists(public_path('build/manifest.json')))
        @vite(['resources/css/app.css','resources/js/app.js'])
    @else
        <link rel="stylesheet" href="{{ asset('siclin.css') }}">
        <script src="{{ asset('siclin.js') }}" defer></script>
    @endif
</head>
<body class="@auth hold-transition sidebar-mini layout-fixed @else hold-transition login-page @endauth">
<a href="#contenido" class="skip-link">Saltar al contenido</a>
@auth
    <div class="wrapper shell">
        <nav class="main-header navbar navbar-expand topbar" aria-label="Barra superior">
            <ul class="navbar-nav topbar-left">
                <li class="nav-item">
                    <button type="button" class="nav-toggle button secondary" aria-label="Menú de navegación" aria-controls="navigation" aria-expanded="false">
                        <i class="fas fa-bars" aria-hidden="true"></i> <span>Menú</span>
                    </button>
                </li>
                <li class="nav-item topbar-title">
                    <span>{{ $title ?? 'Panel' }}</span>
                </li>
            </ul>
            <div class="account">
                <button type="button" class="button secondary theme-toggle" data-theme-toggle aria-pressed="false">Modo oscuro</button>
                <a href="{{ route('account') }}"><i class="far fa-user-circle" aria-hidden="true"></i> Mi cuenta</a>
                <span class="account-user"><strong>{{ auth()->user()->name }}</strong><small>{{ ucfirst(auth()->user()->role) }}</small></span>
            </div>
        </nav>

        <aside class="main-sidebar sidebar-dark-primary elevation-4 sidebar" id="navigation">
            <a href="{{ route('dashboard') }}" class="brand-link brand">
                <span class="brand-mark">S</span>
                <span class="brand-text">SICLIN<small>Unifranz · La Paz</small></span>
            </a>
            <div class="sidebar-inner">
                <nav aria-label="Navegación principal">
                    <a href="{{ route('dashboard') }}" class="nav-link" @if(request()->routeIs('dashboard')) aria-current="page" @endif>
                        <i class="nav-icon fas fa-tachometer-alt" aria-hidden="true"></i><span>Inicio</span>
                    </a>
                    @foreach(config('navigation.'.auth()->user()->role, []) as $group => $links)
                        @php
                            $matches = fn ($link) => request()->routeIs($link[1], $link[1].'.*')
                                && (!isset($link[2]) || request()->route('resource') === $link[2])
                                && ($link[1] !== 'audit' || request()->boolean('access') === isset($link[3]));
                            $active = collect($links)->contains($matches);
                            $icon = $navIcons[$group] ?? 'fas fa-circle';
                        @endphp
                        @if(count($links) === 1)
                            <a href="{{ route($links[0][1], $links[0][2] ?? []) }}{{ $links[0][3] ?? '' }}" class="nav-link" @if($active) aria-current="page" @endif>
                                <i class="nav-icon {{ $icon }}" aria-hidden="true"></i><span>{{ $group }}</span>
                            </a>
                        @else
                            <details class="nav-group" name="navigation-section" @if($active) open @endif>
                                <summary><i class="nav-icon {{ $icon }}" aria-hidden="true"></i><span>{{ $group }}</span><i class="fas fa-chevron-right nav-chevron" aria-hidden="true"></i></summary>
                                @foreach($links as $link)
                                    <a href="{{ route($link[1], $link[2] ?? []) }}{{ $link[3] ?? '' }}" class="nav-link nav-sublink" @if($matches($link)) aria-current="page" @endif>
                                        <i class="far fa-circle nav-subicon" aria-hidden="true"></i><span>{{ $link[0] }}</span>
                                    </a>
                                @endforeach
                            </details>
                        @endif
                    @endforeach
                    <form method="post" action="{{ route('logout') }}" class="sidebar-logout">
                        @csrf
                        <button class="button secondary"><i class="fas fa-sign-out-alt" aria-hidden="true"></i> Cerrar sesión</button>
                    </form>
                </nav>
            </div>
        </aside>

        @php
            $pageApiUrl = match (true) {
                request()->routeIs('dashboard') => route('api.panel.resumen'),
                request()->routeIs('management', 'management.edit') && request()->route('resource') => route('api.management.index', array_filter([
                    'resource' => request()->route('resource'),
                    'buscar' => request()->query('buscar'),
                    'filtro' => request()->query('filtro'),
                ], fn ($v) => $v !== null && $v !== '')),
                request()->routeIs('rotations') => route('api.rotations.index'),
                request()->routeIs('clinical') => route('api.clinical.index'),
                request()->routeIs('reports') => route('api.reports.index'),
                request()->routeIs('shifts') => route('api.shifts.index'),
                default => null,
            };
        @endphp
        <div class="content-wrapper workspace">
            <main id="contenido" class="content" @if($pageApiUrl) data-page-api="{{ $pageApiUrl }}" @endif>
                @if(session('status'))<div class="notice success" role="status">{{ session('status') }}</div>@endif
                @if($errors->any())
                    <div class="notice error" role="alert"><strong>Revisa los datos</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                {{ $slot }}
            </main>
            <footer class="main-footer">
                <span><strong>SICLIN</strong> · UNIFRANZ Sede La Paz · Internado Rotatorio de Medicina</span>
            </footer>
        </div>
        <div class="sidebar-backdrop" data-sidebar-close aria-hidden="true"></div>
    </div>
@else
    <div class="guest">
        <main id="contenido">
            <div class="guest-tools"><button type="button" class="button secondary theme-toggle" data-theme-toggle aria-pressed="false">Modo oscuro</button></div>
            @if(session('status'))<div class="notice success" role="status">{{ session('status') }}</div>@endif
            @if($errors->any())
                <div class="notice error" role="alert"><strong>Revisa los datos</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            {{ $slot }}
        </main>
    </div>
@endauth
</body>
</html>
