SELECT current_database() AS base, host(inet_server_addr()) AS host, inet_server_port() AS puerto;
SELECT count(*) AS tablas FROM pg_tables WHERE schemaname='public';
SELECT count(*) AS claves_foraneas FROM pg_constraint WHERE connamespace='public'::regnamespace AND contype='f';
SELECT count(*) AS controles_check FROM pg_constraint WHERE connamespace='public'::regnamespace AND contype='c';
SELECT count(*) AS inscripciones_vinculadas
FROM public.campaign_registrations r
JOIN public.children b ON b.id=r.child_id
JOIN public.campaigns c ON c.id=r.campaign_id
JOIN public.delivery_points p ON p.id=r.delivery_point_id
JOIN public.organizations o ON o.id=r.organization_id;
DO $proof$
BEGIN
    BEGIN
        INSERT INTO public.delivery_points(sector_id,code,name) VALUES(-1,'TIHI43-FK','Prueba sintética');
        RAISE EXCEPTION 'La restricción FK no rechazó el punto';
    EXCEPTION WHEN foreign_key_violation THEN
        RAISE NOTICE 'Clave foránea verificada (23503)';
    END;
    BEGIN
        INSERT INTO public.campaigns(name,year) VALUES('Prueba sintética',1999);
        RAISE EXCEPTION 'El CHECK no rechazó el año';
    EXCEPTION WHEN check_violation THEN
        RAISE NOTICE 'Restricción CHECK verificada (23514)';
    END;
END
$proof$;