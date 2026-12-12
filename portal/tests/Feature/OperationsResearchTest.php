<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MarkovService;
use App\Services\QueueingService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class OperationsResearchTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function user(string $name): User
    {
        return User::where('email', $name.'@siclin.test')->firstOrFail();
    }

    public function test_mms_queueing_matches_exact_erlang_c_values_and_handles_overload(): void
    {
        $service = new QueueingService;

        $sin = $service->solve(3, 11.0, 4.0);
        $this->assertTrue($sin['estable']);
        $this->assertTrue($sin['sobrecarga']);
        $this->assertEqualsWithDelta(50.80, $sin['wq_minutes'], 0.02);
        $this->assertEqualsWithDelta(91.67, $sin['rho_pct'], 0.05);

        $con = $service->solve(3, 11.0, 5.0);
        $this->assertTrue($con['estable']);
        $this->assertFalse($con['sobrecarga']);
        $this->assertEqualsWithDelta(8.13, $con['wq_minutes'], 0.02);
        $this->assertEqualsWithDelta(73.33, $con['rho_pct'], 0.05);

        $unstable = $service->solve(2, 12.0, 5.0);
        $this->assertFalse($unstable['estable']);
        $this->assertTrue($unstable['sobrecarga']);
        $this->assertNull($unstable['wq_minutes']);
    }

    public function test_markov_chain_computes_stationary_mfpt_forecast_and_traffic_light(): void
    {
        $service = new MarkovService;

        $green = $service->analyze([['period_month' => '2026-01', 'state' => 'E1']]);
        $this->assertSame('semaforo-verde', $green['semaforo']['css_class']);
        $this->assertCount(6, $green['prediccion_6_meses']);
        $this->assertEqualsWithDelta(0.4852, $green['estacionaria']['E1'], 0.002);
        $this->assertEqualsWithDelta(8.57, $green['tiempo_primer_paso']['m13'], 0.05);

        $yellow = $service->analyze([
            ['period_month' => '2026-01', 'state' => 'E1'],
            ['period_month' => '2026-02', 'state' => 'E2'],
        ]);
        $this->assertSame('semaforo-amarillo', $yellow['semaforo']['css_class']);

        $red = $service->analyze([
            ['period_month' => '2026-01', 'state' => 'E2'],
            ['period_month' => '2026-02', 'state' => 'E3'],
        ]);
        $this->assertSame('semaforo-rojo', $red['semaforo']['css_class']);
        $this->assertTrue($red['semaforo']['emergencia_habilitada']);
    }

    public function test_escenarios_and_decision_theory_are_removed_and_io_panels_work(): void
    {
        $this->seed();
        Queue::fake();

        $coordinator = $this->user('coordinador');
        $intern = $this->user('interno');

        // Ayuda route is removed; Escenarios now hosts IO (Colas + Markov)
        $this->actingAs($coordinator)->get('/ayuda')->assertNotFound();
        $this->actingAs($coordinator)->get('/escenarios')
            ->assertOk()
            ->assertSee('Capacidad y Descongestión Hospitalaria')
            ->assertSee('Semáforo Predictivo de Contingencias y Proyección a 6 Meses')
            ->assertDontSee('Matriz de Pagos y Política Recomendada');

        // Strict validations: entry_year >= current year, especialidades only letters
        $this->actingAs($coordinator)->post(route('management.save', 'cohortes'), [
            'name' => 'Cohorte Pasada',
            'entry_year' => now()->year - 1,
            'active' => 1,
        ])->assertSessionHasErrors('entry_year');

        $this->actingAs($coordinator)->post(route('management.save', 'especialidades'), [
            'name' => 'Pediatria 2026!',
        ])->assertSessionHasErrors('name');

        $this->actingAs($coordinator)->post(route('management.save', 'especialidades'), [
            'name' => 'Neurología Clínica',
        ])->assertSessionHasNoErrors();

        // Intern cannot access IO API
        $this->actingAs($intern)->getJson(route('io.dashboard.api'))->assertForbidden();

        // Unified API returns only colas + markov (no decisiones)
        $response = $this->actingAs($coordinator)->getJson(route('io.dashboard.api'))->assertOk();
        $response->assertJsonStructure([
            'resumen_bd' => ['hospitales_activos', 'internos_habilitados', 'plazas_ofertadas'],
            'colas' => ['s_tutores', 'escenarios' => ['E1', 'E2', 'E3']],
            'markov' => ['semaforo', 'prediccion_6_meses', 'estacionaria', 'tiempo_primer_paso', 'umbrales'],
        ]);
        $this->assertArrayNotHasKey('decisiones', $response->json());

        // Panel IO shows Queueing + Markov only (no Decision Theory)
        $this->actingAs($coordinator)->get(route('io.dashboard'))
            ->assertOk()
            ->assertSee('Capacidad y Descongestión Hospitalaria')
            ->assertSee('Semáforo Predictivo de Contingencias y Proyección a 6 Meses')
            ->assertDontSee('Matriz de Pagos y Política Recomendada');

        // Rotations screen does not show Decision Theory
        $this->actingAs($coordinator)->get(route('rotations'))
            ->assertOk()
            ->assertDontSee('Matriz de Pagos y Política Recomendada');
    }

    public function test_coordinator_can_edit_queueing_and_markov_parameters_directly(): void
    {
        $this->seed();
        $coordinator = $this->user('coordinador');
        $hospitalId = DB::table('hospitals')->whereNull('deleted_at')->value('id');

        // Edit M/M/s queueing parameters
        $this->actingAs($coordinator)->post(route('io.queueing.save'), [
            'hospital_id' => $hospitalId,
            'tutors_count' => 4,
            'lambda_e1' => 9.5,
            'lambda_e2' => 12.0,
            'lambda_e3' => 14.0,
            'mu_without_interns' => 4.5,
            'mu_with_interns' => 6.0,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('hospitals', [
            'id' => $hospitalId,
            'tutors_count' => 4,
        ]);

        // Edit Markov matrix P and thresholds directly (manual mode)
        $this->actingAs($coordinator)->post(route('io.markov.config'), [
            'p' => [
                [0.60, 0.25, 0.15],
                [0.25, 0.45, 0.30],
                [0.10, 0.30, 0.60],
            ],
            'umbral_amarillo' => 0.12,
            'umbral_rojo' => 0.28,
            'calibrar_con_historial' => 0,
        ])->assertSessionHasNoErrors();

        $this->actingAs($coordinator)
            ->getJson(route('io.dashboard.api'))
            ->assertOk()
            ->assertJsonPath('markov.matriz_p.0.2', 0.15)
            ->assertJsonPath('markov.umbrales.amarillo', 0.12)
            ->assertJsonPath('markov.umbrales.rojo', 0.28)
            ->assertJsonPath('markov.calibrar_con_historial', false);

        // Register and then delete a monthly observed state
        $this->actingAs($coordinator)->post(route('io.monthly-state.store'), [
            'year_month' => '2026-11',
            'state' => 'E3',
            'notes' => 'Prueba de cierre mensual',
        ])->assertSessionHasNoErrors();

        $rowId = DB::table('monthly_network_states')->where('period_month', '2026-11')->value('id');
        $this->assertNotNull($rowId);

        $this->actingAs($coordinator)->delete(route('io.monthly-state.destroy', $rowId))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('monthly_network_states', ['id' => $rowId]);
    }
}
