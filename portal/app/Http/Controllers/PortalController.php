<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class PortalController extends Controller
{
    public static function topInterns()
    {
        return DB::table('users')
            ->leftJoin('cohorts', 'cohorts.id', '=', 'users.cohort_id')
            ->whereNull('users.deleted_at')
            ->where('users.role', 'interno')
            ->where('users.active', true)
            ->select(
                'users.id',
                'users.name',
                'users.matricula',
                'users.academic_average',
                'users.merit',
                'users.eligible',
                'cohorts.name as cohort'
            )
            ->orderByDesc('users.academic_average')
            ->orderByDesc('users.merit')
            ->orderBy('users.name')
            ->limit(10)
            ->get();
    }

    public function index(): View
    {
        $topInterns = self::topInterns();

        if (auth()->user()->role === 'administrador') {
            return view('admin-dashboard', ['users' => DB::table('users')->whereNull('deleted_at')->count(), 'pending' => DB::table('users')->whereNull('deleted_at')->whereNull('activated_at')->count(), 'approvalPending' => DB::table('users')->whereNull('deleted_at')->where('role', '!=', 'administrador')->whereNull('access_approved_at')->count(), 'failed' => DB::table('audit_logs')->where('action', 'sesion.fallida')->where('created_at', '>=', now()->subDay())->count(), 'topInterns' => $topInterns]);
        }
        $manager = (auth()->user()->managesAcademics());
        $assignments = ClinicalController::assignments()->get();
        $stats = [
            'Rotes asignados' => $assignments->count(),
            $manager ? 'Postulaciones abiertas' : 'Guardias por confirmar' => $manager
                ? DB::table('cycles')->where('status', 'abierta')->where('opens_at', '<=', now())->where('closes_at', '>=', now())->count()
                : DB::table('shifts')->join('shift_batches', 'shift_batches.id', '=', 'shifts.batch_id')->where('shift_batches.status', 'aprobada')->whereIn('assignment_id', $assignments->pluck('id'))->where('performed', false)->count(),
            'Incidencias abiertas' => DB::table('incidents')->where('status', 'abierta')->whereIn('assignment_id', $assignments->pluck('id'))->count(),
        ];
        $actions = match (auth()->user()->role) {
            'coordinador' => [
                ['Postulación y rotes', 'rotations', 'Revisar y publicar asignaciones.'],
                ['Escenarios', 'io.dashboard', 'Teoría de Colas (M/M/s) y Cadenas de Markov.'],
                ['Seguimiento clínico', 'clinical', 'Revisar evaluaciones e incidencias.'],
            ],
            'tutor' => [
                ['Mis internos', 'clinical', 'Registrar asistencia y notas.'],
                ['Disponibilidad y guardias', 'shifts', 'Indicar disponibilidad y ver turnos.'],
                ['Mis reportes', 'reports', 'Descargar libretas.'],
            ],
            default => [
                ['Postulaciones', 'rotations', 'Elegir plazas y ver comprobantes.'],
                ['Mis rotes y solicitudes', 'clinical', 'Ver tu seguimiento o enviar una solicitud.'],
                ['Mi libreta', 'reports', 'Consultar resultados y descargar documentos.'],
            ],
        };

        $notifications = auth()->user()->notifications()->limit(8)->get();

        return view('dashboard', compact('manager', 'assignments', 'stats', 'actions', 'notifications', 'topInterns'));
    }

    public function audit(): View
    {
        return view('audit', ['entries' => DB::table('audit_logs')->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')->select('audit_logs.*', 'users.name')->when(request()->boolean('access'), fn ($q) => $q->where('action', 'like', 'sesion.%'))->orderByDesc('audit_logs.id')->paginate(40)]);
    }

    public function readNotification(string $notification): RedirectResponse
    {
        $row = auth()->user()->notifications()->whereKey($notification)->firstOrFail();
        $row->markAsRead();

        return back()->with('status', 'Notificación marcada como leída.');
    }
}
