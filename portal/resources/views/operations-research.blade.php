<x-layout title="Escenarios">
    <div class="page-heading">
        <div>
            <h1>Escenarios hospitalarios</h1>
            <p class="page-subtitle">Análisis en vivo de capacidad (Teoría de Colas M/M/s) y proyección mensual de contingencias (Cadenas de Markov).</p>
        </div>
    </div>
    <x-io.queueing-panel :io="$io" />
    <x-io.markov-panel :io="$io" />
</x-layout>
