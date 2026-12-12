package bo.unifranz.siclin.optimizer;

import com.fasterxml.jackson.annotation.JsonIgnoreProperties;
import java.util.List;
import java.util.Map;

public final class OptimizerDtos {

    @JsonIgnoreProperties(ignoreUnknown = true)
    public static class OptimizationRequest {
        public List<PlaceDto> plazas;
        public List<InternDto> internos;
        public PolicyDto politica;
        public Map<String, Integer> tutores;
        public Integer segundos;
    }

    @JsonIgnoreProperties(ignoreUnknown = true)
    public static class PlaceDto {
        public String id;
        public Integer capacidad;
        public Integer reserva;
        public String tutorId;
    }

    @JsonIgnoreProperties(ignoreUnknown = true)
    public static class InternDto {
        public String id;
        public Boolean habilitado;
        public Integer merito;
        public List<String> preferencias;
        public List<String> plazasPermitidas;
        public String plazaAnterior;
    }

    @JsonIgnoreProperties(ignoreUnknown = true)
    public static class PolicyDto {
        public Integer pesoPreferencias;
        public Integer pesoMerito;
        public Integer pesoEquilibrio;
        public Integer pesoCambios;
    }
}
