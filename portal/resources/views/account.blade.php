<x-layout title="Mi cuenta">
    <div class="page-heading">
        <div>
            <h1>Mi cuenta</h1>
            <p class="page-subtitle">Actualiza tu contraseña y consulta el estado de tu perfil institucional.</p>
        </div>
    </div>
    <section class="card">
        <p><strong>{{ auth()->user()->name }}</strong> · {{ auth()->user()->email }} · {{ ucfirst(auth()->user()->role) }}</p>
        @if(auth()->user()->role==='interno')
            <p class="help">Matrícula: {{ auth()->user()->matricula ?? 'Pendiente' }} · Habilitación: {{ auth()->user()->eligible ? 'Habilitado' : 'Pendiente de Coordinación' }} · Promedio: {{ auth()->user()->academic_average }} · Méritos: {{ auth()->user()->merit }}.</p>
        @endif
        <form method="post" action="{{ route('account.update') }}">
            @csrf
            <div class="form-grid">
                <x-password-field name="current_password" label="Contraseña actual" autocomplete="current-password" :required="true" />
                <x-password-field label="Nueva contraseña (opcional)" minlength="12" />
                <x-password-field name="password_confirmation" label="Confirmar nueva contraseña" minlength="12" />
            </div>
            <div class="form-actions">
                <button>Guardar mis datos</button>
            </div>
        </form>
    </section>
</x-layout>
