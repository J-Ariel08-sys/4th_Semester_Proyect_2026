<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Services\MarkovService;
use App\Services\QueueingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OperationsResearchController extends Controller
{
    private const MARKOV_SETTINGS_KEY = 'markov_config';

    public function __construct(
        private readonly QueueingService $queueing,
        private readonly MarkovService $markov,
    ) {}

    private function loadMarkovConfig(): array
    {
        $raw = DB::table('settings')->where('key', self::MARKOV_SETTINGS_KEY)->value('value');
        $stored = $raw ? json_decode($raw, true) : [];

        return [
            'matrix' => (is_array($stored['matrix'] ?? null) && count($stored['matrix']) === 3)
                ? $stored['matrix']
                : MarkovService::DEFAULT_MATRIX,
            'umbral_amarillo' => isset($stored['umbral_amarillo'])
                ? (float) $stored['umbral_amarillo']
                : MarkovService::DEFAULT_YELLOW_THRESHOLD,
            'umbral_rojo' => isset($stored['umbral_rojo'])
                ? (float) $stored['umbral_rojo']
                : MarkovService::DEFAULT_RED_THRESHOLD,
            'calibrar_con_historial' => array_key_exists('calibrar_con_historial', $stored)
                ? (bool) $stored['calibrar_con_historial']
                : true,
        ];
    }

    public function buildPayload(?int $hospitalId = null, ?int $cycleId = null): array
    {
        $hospitals = DB::table('hospitals')
            ->whereNull('deleted_at')
            ->where('active', true)
            ->orderBy('name')
            ->get();

        $selectedHospital = $hospitalId
            ? $hospitals->firstWhere('id', $hospitalId)
            : $hospitals->first();

        if (! $selectedHospital) {
            $selectedHospital = (object) [
                'id' => null,
                'name' => 'Red Hospitalaria UNIFRANZ La Paz (referencia)',
                'tutors_count' => 3,
                'lambda_e1' => 8.0,
                'lambda_e2' => 10.0,
                'lambda_e3' => 11.0,
                'mu_without_interns' => 4.0,
                'mu_with_interns' => 5.0,
            ];
        }

        $enabledInterns = DB::table('users')
            ->whereNull('deleted_at')
            ->where('role', 'interno')
            ->where('active', true)
            ->where('eligible', true)
            ->count();

        $placesQuery = DB::table('places')->whereNull('deleted_at');
        if ($cycleId) {
            $placesQuery->where('cycle_id', $cycleId);
        }
        $places = $placesQuery->get();

        $offeredCapacity = (int) $places->sum('capacity');
        $hospitalCapacity = $selectedHospital->id
            ? (int) $places->where('hospital_id', $selectedHospital->id)->sum('capacity')
            : $offeredCapacity;

        $monthlyStates = DB::table('monthly_network_states')
            ->orderBy('period_month')
            ->get();

        $colas = $this->queueing->compareHospital($selectedHospital, $enabledInterns, $hospitalCapacity);
        $markovConfig = $this->loadMarkovConfig();
        $markov = $this->markov->analyze(
            $monthlyStates->all(),
            $markovConfig['matrix'],
            $markovConfig['umbral_amarillo'],
            $markovConfig['umbral_rojo'],
            $markovConfig['calibrar_con_historial'],
        );

        return [
            'generado_en' => now()->toIso8601String(),
            'hospitales_disponibles' => $hospitals->map(fn ($h) => [
                'id' => $h->id,
                'name' => $h->name,
                'tutors_count' => (int) ($h->tutors_count ?? 3),
                'lambda_e1' => (float) ($h->lambda_e1 ?? 8.0),
                'lambda_e2' => (float) ($h->lambda_e2 ?? 10.0),
                'lambda_e3' => (float) ($h->lambda_e3 ?? 11.0),
                'mu_without_interns' => (float) ($h->mu_without_interns ?? 4.0),
                'mu_with_interns' => (float) ($h->mu_with_interns ?? 5.0),
            ])->values()->all(),
            'resumen_bd' => [
                'hospitales_activos' => $hospitals->count(),
                'internos_habilitados' => $enabledInterns,
                'plazas_ofertadas' => $offeredCapacity,
                'meses_markov' => $monthlyStates->count(),
            ],
            'colas' => $colas,
            'markov' => $markov,
            'historial_mensual' => $monthlyStates->reverse()->take(12)->values()->map(fn ($row) => [
                'id' => $row->id,
                'year_month' => $row->period_month,
                'state' => $row->state,
                'label' => MarkovService::STATE_LABELS[$row->state] ?? $row->state,
                'notes' => $row->notes,
            ])->all(),
        ];
    }

    public function index(Request $request): View
    {
        $hospitalId = $request->integer('hospital_id') ?: null;
        $cycleId = $request->integer('cycle_id') ?: null;
        $io = $this->buildPayload($hospitalId, $cycleId);

        return view('operations-research', compact('io'));
    }

    public function dashboardApi(Request $request): JsonResponse
    {
        $hospitalId = $request->integer('hospital_id') ?: null;
        $cycleId = $request->integer('cycle_id') ?: null;

        return response()->json($this->buildPayload($hospitalId, $cycleId));
    }

    public function updateQueueingParams(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'hospital_id' => ['required', 'integer', Rule::exists('hospitals', 'id')->whereNull('deleted_at')],
            'tutors_count' => 'required|integer|between:1,100',
            'lambda_e1' => 'required|numeric|between:0.1,500',
            'lambda_e2' => 'required|numeric|between:0.1,500',
            'lambda_e3' => 'required|numeric|between:0.1,500',
            'mu_without_interns' => 'required|numeric|between:0.1,500',
            'mu_with_interns' => 'required|numeric|between:0.1,500',
        ]);

        DB::table('hospitals')
            ->where('id', $data['hospital_id'])
            ->update([
                'tutors_count' => $data['tutors_count'],
                'lambda_e1' => $data['lambda_e1'],
                'lambda_e2' => $data['lambda_e2'],
                'lambda_e3' => $data['lambda_e3'],
                'mu_without_interns' => $data['mu_without_interns'],
                'mu_with_interns' => $data['mu_with_interns'],
                'updated_at' => now(),
            ]);

        Audit::record('colas.parametros_actualizados', [
            'hospital_id' => (int) $data['hospital_id'],
            's' => (int) $data['tutors_count'],
        ]);

        $message = 'Parámetros de Teoría de Colas (M/M/s) actualizados y recalculados.';
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'dashboard' => $this->buildPayload((int) $data['hospital_id']),
            ]);
        }

        return redirect()
            ->to(route('io.dashboard', ['hospital_id' => $data['hospital_id']]).'#io-colas')
            ->with('status', $message);
    }

    public function updateMarkovConfig(Request $request): RedirectResponse|JsonResponse
    {
        if ($request->boolean('reset')) {
            DB::table('settings')->where('key', self::MARKOV_SETTINGS_KEY)->delete();
            Audit::record('markov.config_restablecida', []);
            $message = 'Matriz de transición P y umbrales de Markov restablecidos a los valores por defecto.';
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'message' => $message,
                    'dashboard' => $this->buildPayload(),
                ]);
            }

            return back()->with('status', $message);
        }

        $data = $request->validate([
            'p' => 'required|array|size:3',
            'p.*' => 'required|array|size:3',
            'p.*.*' => 'required|numeric|between:0.01,0.98',
            'umbral_amarillo' => 'required|numeric|between:0.01,0.90',
            'umbral_rojo' => 'required|numeric|between:0.02,0.99|gt:umbral_amarillo',
            'calibrar_con_historial' => 'boolean',
        ]);

        $matrix = [];
        foreach ([0, 1, 2] as $i) {
            $row = array_map(fn ($v) => round((float) $v, 4), array_values($data['p'][$i]));
            $sum = array_sum($row);
            if (abs($sum - 1.0) > 0.015) {
                $state = MarkovService::STATES[$i];
                throw ValidationException::withMessages([
                    "p.$i" => "La fila {$state} de la matriz P debe sumar 1.00 (suma actual: ".number_format($sum, 2).').',
                ]);
            }
            $row[2] = round(1.0 - $row[0] - $row[1], 4);
            $matrix[] = $row;
        }

        $payload = [
            'matrix' => $matrix,
            'umbral_amarillo' => round((float) $data['umbral_amarillo'], 2),
            'umbral_rojo' => round((float) $data['umbral_rojo'], 2),
            'calibrar_con_historial' => $request->boolean('calibrar_con_historial'),
        ];

        DB::table('settings')->updateOrInsert(
            ['key' => self::MARKOV_SETTINGS_KEY],
            ['value' => json_encode($payload), 'updated_at' => now()]
        );

        Audit::record('markov.config_actualizada', [
            'calibrar_con_historial' => $payload['calibrar_con_historial'],
            'umbral_amarillo' => $payload['umbral_amarillo'],
            'umbral_rojo' => $payload['umbral_rojo'],
        ]);

        $message = 'Parámetros de Cadenas de Markov (matriz P y umbrales) guardados y recalculados.';
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'dashboard' => $this->buildPayload(),
            ]);
        }

        return back()->with('status', $message);
    }

    public function storeMonthlyState(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'year_month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'state' => ['required', Rule::in(MarkovService::STATES)],
            'notes' => 'nullable|string|max:1000',
        ]);

        DB::transaction(function () use ($data) {
            $existing = DB::table('monthly_network_states')
                ->where('period_month', $data['year_month'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                DB::table('monthly_network_states')
                    ->where('id', $existing->id)
                    ->update([
                        'state' => $data['state'],
                        'notes' => $data['notes'] ?? null,
                        'recorded_by' => auth()->id(),
                        'updated_at' => now(),
                    ]);
            } else {
                DB::table('monthly_network_states')->insert([
                    'period_month' => $data['year_month'],
                    'state' => $data['state'],
                    'notes' => $data['notes'] ?? null,
                    'recorded_by' => auth()->id(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            Audit::record('markov.cierre_mensual', [
                'mes' => $data['year_month'],
                'estado' => $data['state'],
            ]);
        });

        $message = "Cierre mensual {$data['year_month']} ({$data['state']}) registrado. Matriz de Markov y semáforo actualizados.";
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'dashboard' => $this->buildPayload(),
            ]);
        }

        return back()->with('status', $message);
    }

    public function deleteMonthlyState(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $row = DB::table('monthly_network_states')->find($id);
        abort_unless($row, 404);
        DB::table('monthly_network_states')->where('id', $id)->delete();
        Audit::record('markov.cierre_eliminado', ['mes' => $row->period_month, 'estado' => $row->state]);

        $message = "Registro mensual {$row->period_month} eliminado. Cadena de Markov recalculada.";
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'dashboard' => $this->buildPayload(),
            ]);
        }

        return back()->with('status', $message);
    }
}
