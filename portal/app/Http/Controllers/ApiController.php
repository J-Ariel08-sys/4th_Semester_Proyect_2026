<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class ApiController extends Controller
{
    public function panelResumen(): JsonResponse
    {
        $user = auth()->user();

        if ($user->role === 'administrador') {
            $stats = [
                'Usuarios activos' => DB::table('users')->whereNull('deleted_at')->count(),
                'Pendientes de activación' => DB::table('users')->whereNull('deleted_at')->whereNull('activated_at')->count(),
                'Pendientes de habilitación' => DB::table('users')->whereNull('deleted_at')->where('role', '!=', 'administrador')->whereNull('access_approved_at')->count(),
                'Intentos fallidos (24h)' => DB::table('audit_logs')->where('action', 'sesion.fallida')->where('created_at', '>=', now()->subDay())->count(),
            ];

            return response()->json([
                'ok' => true,
                'role' => $user->role,
                'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email],
                'stats' => $stats,
                'top_interns' => PortalController::topInterns(),
                'generated_at' => now()->toIso8601String(),
            ]);
        }

        $manager = $user->managesAcademics();
        $assignments = ClinicalController::assignments()->get();
        $stats = [
            'Rotes asignados' => $assignments->count(),
            $manager ? 'Postulaciones abiertas' : 'Guardias por confirmar' => $manager
                ? DB::table('cycles')->where('status', 'abierta')->where('opens_at', '<=', now())->where('closes_at', '>=', now())->count()
                : DB::table('shifts')->join('shift_batches', 'shift_batches.id', '=', 'shifts.batch_id')->where('shift_batches.status', 'aprobada')->whereIn('assignment_id', $assignments->pluck('id'))->where('performed', false)->count(),
            'Incidencias abiertas' => DB::table('incidents')->where('status', 'abierta')->whereIn('assignment_id', $assignments->pluck('id'))->count(),
        ];

        return response()->json([
            'ok' => true,
            'role' => $user->role,
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email],
            'stats' => $stats,
            'top_interns' => PortalController::topInterns(),
            'recent_assignments' => $assignments->sortByDesc('id')->take(5)->values()->all(),
            'unread_notifications' => $user->unreadNotifications()->count(),
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    public function gestionIndex(Request $request, string $resource): JsonResponse
    {
        $definitions = ManagementController::definitions();
        abort_unless(isset($definitions[$resource]), 404);
        if ($resource === 'usuarios') {
            abort_unless(auth()->user()->role === 'administrador', 403);
        } else {
            abort_unless(auth()->user()->managesAcademics(), 403);
        }

        $definition = $definitions[$resource];
        $query = DB::table($definition['table'])->whereNull('deleted_at')
            ->when($resource === 'habilitaciones', fn ($q) => $q->where('role', '!=', 'administrador')->orderByRaw('access_approved_at IS NOT NULL'))
            ->when(in_array($resource, ['internos', 'tutores'], true), fn ($q) => $q->where('role', $resource === 'internos' ? 'interno' : 'tutor'));

        $allowedFilters = match ($resource) {
            'internos' => ['todos', 'name', 'matricula', 'email'],
            'tutores' => ['todos', 'name', 'email'],
            'usuarios', 'habilitaciones' => ['todos', 'name', 'email', 'matricula', 'role'],
            default => ['todos'],
        };
        $rawFilter = $request->query('filtro', 'todos');
        $filter = is_string($rawFilter) && in_array($rawFilter, $allowedFilters, true) ? $rawFilter : 'todos';

        $term = $request->query('buscar');
        $search = $definition['table'] === 'users' && is_string($term) ? mb_substr(trim($term), 0, 120) : '';
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            if ($filter === 'todos') {
                $query->where(function ($q) use ($pattern, $allowedFilters) {
                    $q->whereLike('name', $pattern)->orWhereLike('email', $pattern)->orWhereLike('matricula', $pattern);
                    if (in_array('role', $allowedFilters, true)) {
                        $q->orWhereLike('role', $pattern);
                    }
                });
            } else {
                $query->whereLike($filter, $pattern);
            }
        }

        $paginated = $query->orderByDesc('id')->paginate(20);
        $items = collect($paginated->items())->map(function ($row) {
            $arr = (array) $row;
            unset($arr['password'], $arr['remember_token']);

            return $arr;
        })->values()->all();

        return response()->json([
            'ok' => true,
            'resource' => $resource,
            'title' => $definition['title'],
            'buscar' => $search,
            'total' => $paginated->total(),
            'current_page' => $paginated->currentPage(),
            'last_page' => $paginated->lastPage(),
            'data' => $items,
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    public function rotesIndex(): JsonResponse
    {
        $cycles = DB::table('cycles')
            ->leftJoin('specialties', 'specialties.id', '=', 'cycles.specialty_id')
            ->leftJoin('cohorts', 'cohorts.id', '=', 'cycles.cohort_id')
            ->whereNull('cycles.deleted_at')
            ->select('cycles.id', 'cycles.name', 'cycles.status', 'cycles.starts_on', 'cycles.ends_on', 'specialties.name as specialty', 'cohorts.name as cohort')
            ->orderByDesc('cycles.id')
            ->limit(25)
            ->get();

        $runs = DB::table('optimization_runs')
            ->select('id', 'cycle_id', 'execution_status', 'plan_status', 'created_at')
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        return response()->json([
            'ok' => true,
            'cycles_count' => $cycles->count(),
            'cycles' => $cycles,
            'optimization_runs' => $runs,
            'quarkus' => $this->probeQuarkus(),
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    public function quarkusEstado(): JsonResponse
    {
        return response()->json($this->probeQuarkus());
    }

    private function probeQuarkus(): array
    {
        $url = rtrim((string) config('services.quarkus.url', ''), '/');
        if ($url === '') {
            return ['status' => 'DISABLED', 'engine' => 'php-min-cost-flow/1'];
        }
        try {
            $res = Http::timeout(3)->acceptJson()->get($url.'/api/health');
            if ($res->successful()) {
                return array_merge(['ok' => true, 'url' => $url], $res->json() ?? []);
            }

            return ['ok' => false, 'status' => 'ERROR', 'http_status' => $res->status()];
        } catch (Throwable $e) {
            return ['ok' => false, 'status' => 'UNREACHABLE', 'error' => $e->getMessage()];
        }
    }

    public function seguimientoIndex(): JsonResponse
    {
        $assignments = ClinicalController::assignments()->limit(25)->get();
        $incidents = DB::table('incidents')
            ->whereIn('assignment_id', $assignments->pluck('id'))
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        return response()->json([
            'ok' => true,
            'assignments_count' => $assignments->count(),
            'assignments' => $assignments,
            'incidents' => $incidents,
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    public function reportesIndex(): JsonResponse
    {
        $manager = auth()->user()->managesAcademics();
        $reports = DB::table('reports')
            ->join('cycles', 'cycles.id', '=', 'reports.cycle_id')
            ->select('reports.id', 'reports.cycle_id', 'cycles.name as cycle', 'reports.token', 'reports.created_at')
            ->when(! auth()->user()->isAdministrator(), fn ($query) => $query->where(function ($query) use ($manager) {
                $query->where('reports.user_id', auth()->id());
                if ($manager) {
                    $query->orWhereNull('reports.user_id');
                }
            }))
            ->orderByDesc('reports.id')
            ->limit(25)
            ->get();

        return response()->json([
            'ok' => true,
            'reports_count' => $reports->count(),
            'reports' => $reports,
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    public function guardiasIndex(): JsonResponse
    {
        $batches = DB::table('shift_batches')
            ->select('id', 'name', 'rest_hours', 'status', 'execution_status', 'created_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        return response()->json([
            'ok' => true,
            'batches_count' => $batches->count(),
            'batches' => $batches,
            'generated_at' => now()->toIso8601String(),
        ]);
    }
}
