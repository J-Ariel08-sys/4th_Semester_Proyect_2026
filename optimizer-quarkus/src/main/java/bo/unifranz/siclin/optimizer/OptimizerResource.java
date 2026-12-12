package bo.unifranz.siclin.optimizer;

import bo.unifranz.siclin.optimizer.OptimizerDtos.OptimizationRequest;
import jakarta.inject.Inject;
import jakarta.ws.rs.Consumes;
import jakarta.ws.rs.GET;
import jakarta.ws.rs.POST;
import jakarta.ws.rs.Path;
import jakarta.ws.rs.Produces;
import jakarta.ws.rs.core.MediaType;
import jakarta.ws.rs.core.Response;
import java.time.Instant;
import java.util.LinkedHashMap;
import java.util.Map;

@Path("/api")
@Produces(MediaType.APPLICATION_JSON)
@Consumes(MediaType.APPLICATION_JSON)
public class OptimizerResource {

    @Inject
    MinCostFlowSolver solver;

    @GET
    @Path("/health")
    public Response health() {
        Map<String, Object> body = new LinkedHashMap<>();
        body.put("status", "UP");
        body.put("service", "siclin-optimizer-quarkus");
        body.put("engine", MinCostFlowSolver.VERSION);
        body.put("java_version", System.getProperty("java.version"));
        body.put("timestamp", Instant.now().toString());
        return Response.ok(body).build();
    }

    @POST
    @Path("/optimizar/rotes")
    public Response optimizeRotations(OptimizationRequest request) {
        try {
            Map<String, Object> result = solver.solve(request);
            return Response.ok(result).build();
        } catch (IllegalArgumentException ex) {
            return Response.status(422).entity(Map.of("error", ex.getMessage())).build();
        }
    }
}
