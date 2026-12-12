@props(['interns'])
<section class="card" id="top-internos">
    <div class="card-head">
        <div>
            <p class="eyebrow">Mérito académico · PostgreSQL en vivo</p>
            <h2>Top 10 internos con mejores promedios</h2>
        </div>
        @if(auth()->user()->managesAcademics())
            <a class="button secondary small" href="{{ route('management', 'internos') }}">Ver todos los internos →</a>
        @endif
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Interno</th>
                    <th>Matrícula</th>
                    <th>Cohorte</th>
                    <th>Promedio</th>
                    <th>Méritos</th>
                    <th>Estado</th>
                </tr>
            </thead>
            <tbody>
                @forelse($interns as $index => $intern)
                    <tr>
                        <td><span class="badge {{ $index < 3 ? '' : 'neutral' }}">#{{ $index + 1 }}</span></td>
                        <td><strong>{{ $intern->name }}</strong></td>
                        <td>{{ $intern->matricula ?? '—' }}</td>
                        <td>{{ $intern->cohort ?? 'Sin cohorte' }}</td>
                        <td><strong>{{ number_format((float) $intern->academic_average, 2) }}</strong></td>
                        <td>{{ (int) $intern->merit }}</td>
                        <td><span class="badge {{ $intern->eligible ? '' : 'pending' }}">{{ $intern->eligible ? 'Habilitado' : 'Pendiente' }}</span></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="empty">Todavía no hay internos registrados con promedio académico.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
