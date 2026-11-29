-- Aplicar en Supabase antes de habilitar la sección de rutas.
-- Asigna buses a rutas y deja paradas sin ruta cuando no están asignadas.
ALTER TABLE public.rutas
    ADD COLUMN IF NOT EXISTS id_bus uuid
    REFERENCES public.buses(id_bus) ON DELETE SET NULL;

CREATE UNIQUE INDEX IF NOT EXISTS idx_rutas_bus_activo
    ON public.rutas(id_bus)
    WHERE id_bus IS NOT NULL AND estado = true;

ALTER TABLE public.paradas
    ALTER COLUMN id_ruta DROP NOT NULL,
    ALTER COLUMN orden DROP NOT NULL;

CREATE OR REPLACE FUNCTION public.guardar_ruta(
    p_id_ruta uuid,
    p_nombre text,
    p_id_bus uuid,
    p_paradas uuid[]
)
RETURNS uuid
LANGUAGE plpgsql
SET search_path = public
AS $$
DECLARE
    v_id_ruta uuid;
    v_capacidad integer;
    v_estudiantes integer;
    v_paradas_validas integer;
    v_parada record;
    v_zona record;
BEGIN
    p_paradas := COALESCE(p_paradas, ARRAY[]::uuid[]);

    IF p_nombre IS NULL OR length(trim(p_nombre)) = 0 OR length(p_nombre) > 100 THEN
        RAISE EXCEPTION 'El nombre de la ruta es obligatorio y no puede superar 100 caracteres.';
    END IF;

    IF cardinality(p_paradas) <> (
        SELECT count(DISTINCT elementos.id_parada)
        FROM unnest(p_paradas) AS elementos(id_parada)
    ) THEN
        RAISE EXCEPTION 'La ruta contiene ubicaciones duplicadas.';
    END IF;

    SELECT count(*) INTO v_paradas_validas
    FROM public.paradas
    WHERE id_parada = ANY(p_paradas) AND estado = true;

    IF v_paradas_validas <> cardinality(p_paradas) THEN
        RAISE EXCEPTION 'Una o más ubicaciones no existen o están inactivas.';
    END IF;

    SELECT capacidad INTO v_capacidad
    FROM public.buses
    WHERE id_bus = p_id_bus AND estado = true
    FOR UPDATE;

    IF v_capacidad IS NULL THEN
        RAISE EXCEPTION 'El bus seleccionado no existe o está inactivo.';
    END IF;

    IF p_id_ruta IS NOT NULL THEN
        SELECT id_ruta INTO v_id_ruta
        FROM public.rutas
        WHERE id_ruta = p_id_ruta AND estado = true
        FOR UPDATE;

        IF v_id_ruta IS NULL THEN
            RAISE EXCEPTION 'La ruta seleccionada no existe o está inactiva.';
        END IF;
    END IF;

    IF p_id_ruta IS NULL THEN
        INSERT INTO public.rutas (nombre, id_bus)
        VALUES (trim(p_nombre), p_id_bus)
        RETURNING id_ruta INTO v_id_ruta;
    ELSE
        UPDATE public.rutas
        SET nombre = trim(p_nombre), id_bus = p_id_bus
        WHERE id_ruta = v_id_ruta;
    END IF;

    IF EXISTS (
        SELECT 1
        FROM public.rutas
        WHERE id_bus = p_id_bus
          AND estado = true
          AND id_ruta <> v_id_ruta
    ) THEN
        RAISE EXCEPTION 'El bus seleccionado ya está asignado a otra ruta activa.';
    END IF;

    SELECT count(DISTINCT ez.id_estudiante) INTO v_estudiantes
    FROM public.estudiantes_zonas AS ez
    JOIN public.estudiantes AS e ON e.id_estudiante = ez.id_estudiante
    WHERE ez.id_parada = ANY(p_paradas)
      AND ez.estado = true
      AND e.estado = true;

    IF v_estudiantes > v_capacidad THEN
        RAISE EXCEPTION 'La cantidad de estudiantes supera la capacidad del bus seleccionado.';
    END IF;

    IF EXISTS (
        SELECT ez.id_estudiante
        FROM public.estudiantes_zonas AS ez
        JOIN public.estudiantes AS e ON e.id_estudiante = ez.id_estudiante
        WHERE ez.id_parada = ANY(p_paradas)
          AND ez.estado = true
          AND e.estado = true
        GROUP BY ez.id_estudiante
        HAVING count(DISTINCT ez.id_parada) > 1
    ) THEN
        RAISE EXCEPTION 'Un estudiante no puede estar asignado a más de una parada de la misma ruta.';
    END IF;

    SET CONSTRAINTS estudiantes_zonas_parada_fk DEFERRED;

    UPDATE public.estudiantes_zonas
    SET id_parada = NULL, estado = false
    WHERE id_ruta = v_id_ruta
      AND id_parada IS NOT NULL
      AND NOT (id_parada = ANY(p_paradas));

    UPDATE public.paradas
    SET id_ruta = NULL, orden = NULL
    WHERE id_ruta = v_id_ruta
      AND NOT (id_parada = ANY(p_paradas));

    FOR v_zona IN
        SELECT DISTINCT ez.id_estudiante, ez.id_parada
        FROM public.estudiantes_zonas AS ez
        JOIN public.estudiantes AS e ON e.id_estudiante = ez.id_estudiante
        WHERE ez.id_parada = ANY(p_paradas)
          AND ez.estado = true
          AND e.estado = true
    LOOP
        INSERT INTO public.estudiantes_zonas (
            id_estudiante, id_ruta, id_parada, estado
        )
        VALUES (
            v_zona.id_estudiante, v_id_ruta, v_zona.id_parada, true
        )
        ON CONFLICT (id_estudiante, id_ruta)
        DO UPDATE SET id_parada = EXCLUDED.id_parada, estado = true;
    END LOOP;

    UPDATE public.estudiantes_zonas
    SET id_parada = NULL, estado = false
    WHERE id_parada = ANY(p_paradas)
      AND id_ruta <> v_id_ruta;

    UPDATE public.paradas
    SET orden = NULL
    WHERE id_parada = ANY(p_paradas);

    FOR v_parada IN
        SELECT seleccion.id_parada, seleccion.posicion::integer AS orden
        FROM unnest(p_paradas) WITH ORDINALITY AS seleccion(id_parada, posicion)
    LOOP
        UPDATE public.paradas
        SET id_ruta = v_id_ruta, orden = v_parada.orden
        WHERE id_parada = v_parada.id_parada;
    END LOOP;

    RETURN v_id_ruta;
END;
$$;

REVOKE ALL ON FUNCTION public.guardar_ruta(uuid, text, uuid, uuid[]) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION public.guardar_ruta(uuid, text, uuid, uuid[]) TO authenticated;
