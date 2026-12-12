package bo.unifranz.siclin.optimizer;

import bo.unifranz.siclin.optimizer.OptimizerDtos.InternDto;
import bo.unifranz.siclin.optimizer.OptimizerDtos.OptimizationRequest;
import bo.unifranz.siclin.optimizer.OptimizerDtos.PlaceDto;
import bo.unifranz.siclin.optimizer.OptimizerDtos.PolicyDto;
import jakarta.enterprise.context.ApplicationScoped;
import java.util.ArrayDeque;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.HashMap;
import java.util.HashSet;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;
import java.util.Set;

/**
 * Successive shortest augmenting paths (Min-Cost Max-Flow) solver running natively on Quarkus.
 * Maximizes coverage first, then minimizes cost according to policy weights (preferences, merit, balance, churn).
 */
@ApplicationScoped
public class MinCostFlowSolver {

    public static final String VERSION = "quarkus-min-cost-flow/1";

    private static final class Edge {
        final int to;
        int capacity;
        final long cost;

        Edge(int to, int capacity, long cost) {
            this.to = to;
            this.capacity = capacity;
            this.cost = cost;
        }
    }

    private int addEdge(List<List<Integer>> graph, List<Edge> edges, int from, int to, int capacity, long cost) {
        int id = edges.size();
        edges.add(new Edge(to, capacity, cost));
        edges.add(new Edge(from, 0, -cost));
        graph.get(from).add(id);
        graph.get(to).add(id + 1);
        return id;
    }

    public Map<String, Object> solve(OptimizationRequest input) {
        long started = System.nanoTime();
        validate(input);

        int source = 0;
        int next = 1;
        Map<String, Integer> internNodes = new HashMap<>();
        Map<String, Integer> placeNodes = new HashMap<>();
        Map<String, Integer> tutorNodes = new HashMap<>();

        for (InternDto intern : input.internos) {
            internNodes.put(intern.id, next++);
        }
        for (PlaceDto place : input.plazas) {
            placeNodes.put(place.id, next++);
        }
        Map<String, Integer> tutores = input.tutores != null ? input.tutores : Map.of();
        for (String tutorId : tutores.keySet()) {
            tutorNodes.put(tutorId, next++);
        }
        int sink = next++;

        List<List<Integer>> graph = new ArrayList<>(next);
        for (int i = 0; i < next; i++) {
            graph.add(new ArrayList<>());
        }
        List<Edge> edges = new ArrayList<>();
        Map<String, Map<String, Integer>> choices = new HashMap<>();
        PolicyDto policy = input.politica;

        int eligible = 0;
        for (InternDto intern : input.internos) {
            if (!Boolean.TRUE.equals(intern.habilitado)) {
                continue;
            }
            eligible++;
            addEdge(graph, edges, source, internNodes.get(intern.id), 1, 0);
            Set<String> allowed = intern.plazasPermitidas != null ? new HashSet<>(intern.plazasPermitidas) : null;
            List<String> prefs = intern.preferencias != null ? intern.preferencias : List.of();
            Map<String, Integer> internChoices = new LinkedHashMap<>();
            for (PlaceDto place : input.plazas) {
                if (allowed != null && !allowed.contains(place.id)) {
                    continue;
                }
                int rank = prefs.indexOf(place.id);
                long satisfaction = rank < 0 ? 0L : (100L * (prefs.size() - rank)) / prefs.size();
                long utility = satisfaction * policy.pesoPreferencias
                        + (satisfaction * intern.merito * policy.pesoMerito) / 100L;
                if (intern.plazaAnterior != null && !intern.plazaAnterior.equals(place.id)) {
                    utility -= 100L * policy.pesoCambios;
                }
                int edgeId = addEdge(graph, edges, internNodes.get(intern.id), placeNodes.get(place.id), 1, -utility);
                internChoices.put(place.id, edgeId);
            }
            choices.put(intern.id, internChoices);
        }

        for (PlaceDto place : input.plazas) {
            int capacity = place.capacidad - place.reserva;
            int target = place.tutorId != null ? tutorNodes.get(place.tutorId) : sink;
            int denom = Math.max(1, capacity);
            for (int unit = 1; unit <= Math.min(capacity, eligible); unit++) {
                long cost = ((long) policy.pesoEquilibrio * unit * unit * 100L) / denom
                        - ((long) policy.pesoEquilibrio * (unit - 1) * (unit - 1) * 100L) / denom;
                addEdge(graph, edges, placeNodes.get(place.id), target, 1, cost);
            }
        }

        for (Map.Entry<String, Integer> entry : tutores.entrySet()) {
            int capacity = entry.getValue();
            int denom = Math.max(1, capacity);
            int tutorNode = tutorNodes.get(entry.getKey());
            for (int unit = 1; unit <= Math.min(capacity, eligible); unit++) {
                long cost = ((long) policy.pesoEquilibrio * unit * unit * 100L) / denom
                        - ((long) policy.pesoEquilibrio * (unit - 1) * (unit - 1) * 100L) / denom;
                addEdge(graph, edges, tutorNode, sink, 1, cost);
            }
        }

        int flow = 0;
        long totalCost = 0;
        boolean timedOut = false;
        long deadline = started + input.segundos * 1_000_000_000L;

        long[] distance = new long[next];
        int[] parent = new int[next];
        boolean[] queued = new boolean[next];
        ArrayDeque<Integer> queue = new ArrayDeque<>();

        while (flow < eligible) {
            Arrays.fill(distance, Long.MAX_VALUE / 4);
            Arrays.fill(parent, -1);
            Arrays.fill(queued, false);
            queue.clear();

            distance[source] = 0;
            queue.add(source);
            queued[source] = true;

            while (!queue.isEmpty()) {
                if (System.nanoTime() > deadline) {
                    timedOut = true;
                    break;
                }
                int node = queue.poll();
                queued[node] = false;
                for (int edgeId : graph.get(node)) {
                    Edge e = edges.get(edgeId);
                    if (e.capacity > 0 && distance[e.to] > distance[node] + e.cost) {
                        distance[e.to] = distance[node] + e.cost;
                        parent[e.to] = edgeId;
                        if (!queued[e.to]) {
                            queue.add(e.to);
                            queued[e.to] = true;
                        }
                    }
                }
            }
            if (timedOut || parent[sink] == -1) {
                break;
            }
            for (int node = sink; node != source; node = edges.get(parent[node] ^ 1).to) {
                edges.get(parent[node]).capacity--;
                edges.get(parent[node] ^ 1).capacity++;
            }
            flow++;
            totalCost += distance[sink];
        }

        List<Map<String, Object>> assignments = new ArrayList<>();
        List<Map<String, Object>> pending = new ArrayList<>();
        Map<String, Integer> occupancy = new LinkedHashMap<>();
        int usableCapacity = 0;
        for (PlaceDto place : input.plazas) {
            occupancy.put(place.id, 0);
            usableCapacity += (place.capacidad - place.reserva);
        }

        int firstPrefs = 0;
        for (InternDto intern : input.internos) {
            boolean assigned = false;
            Map<String, Integer> internChoices = choices.getOrDefault(intern.id, Map.of());
            List<String> prefs = intern.preferencias != null ? intern.preferencias : List.of();
            for (Map.Entry<String, Integer> ch : internChoices.entrySet()) {
                if (edges.get(ch.getValue()).capacity == 0) {
                    String placeId = ch.getKey();
                    int rank = prefs.indexOf(placeId);
                    Map<String, Object> item = new LinkedHashMap<>();
                    item.put("internoId", intern.id);
                    item.put("plazaId", placeId);
                    item.put("preferencia", rank < 0 ? null : rank + 1);
                    assignments.add(item);
                    occupancy.put(placeId, occupancy.getOrDefault(placeId, 0) + 1);
                    if (rank == 0) {
                        firstPrefs++;
                    }
                    assigned = true;
                    break;
                }
            }
            if (!assigned) {
                Map<String, Object> pend = new LinkedHashMap<>();
                pend.put("internoId", intern.id);
                pend.put("motivo", !Boolean.TRUE.equals(intern.habilitado)
                        ? "NO_HABILITADO_O_INCOMPATIBLE"
                        : (timedOut ? "SIN_SOLUCION_COMPLETA_EN_EL_LIMITE" : "CAPACIDAD_COMPATIBLE_INSUFICIENTE"));
                pending.add(pend);
            }
        }

        Map<String, Object> result = new LinkedHashMap<>();
        result.put("estado", pending.isEmpty() ? "PROPUESTA_COMPLETA" : "PROPUESTA_CON_PENDIENTES");
        result.put("requiereAprobacion", true);
        result.put("hardScore", 0);
        result.put("mediumScore", flow - eligible);
        result.put("softScore", -totalCost);
        result.put("asignaciones", assignments);
        result.put("pendientes", pending);
        result.put("ocupacion", occupancy);
        result.put("capacidadUtilizable", usableCapacity);
        result.put("primerasPreferencias", firstPrefs);
        result.put("engine", VERSION);
        result.put("search_complete", !timedOut);
        result.put("duration_ms", (System.nanoTime() - started) / 1_000_000L);
        return result;
    }

    private void validate(OptimizationRequest input) {
        if (input == null || input.plazas == null || input.internos == null || input.politica == null
                || input.segundos == null || input.segundos < 1 || input.segundos > 60
                || input.plazas.size() > 500 || input.internos.size() > 500
                || (long) input.internos.size() * input.plazas.size() > 100_000L) {
            throw new IllegalArgumentException("Datos inválidos para el motor Quarkus de asignación.");
        }
        PolicyDto p = input.politica;
        if (p.pesoPreferencias == null || p.pesoMerito == null || p.pesoEquilibrio == null || p.pesoCambios == null) {
            throw new IllegalArgumentException("Política de pesos incompleta.");
        }
    }
}
