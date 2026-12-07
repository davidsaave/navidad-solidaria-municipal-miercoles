-- ============================================================================
-- DATOS INICIALES DE PRUEBA (DML)
-- Todos los datos son ficticios. Los niños se registran sin RUT y no se
-- incluyen apoderados, porque el RUT del apoderado se guarda cifrado con la
-- clave de cada instalación y no puede escribirse directamente en SQL.
-- ============================================================================

-- Territorios
INSERT INTO public.sectors (code, name, created_at, updated_at) VALUES
    ('CENTRO', 'Sector Centro', now(), now()),
    ('NORTE', 'Sector Norte', now(), now()),
    ('SUR', 'Sector Sur', now(), now());

-- Organizaciones participantes, cada una dentro de su sector
INSERT INTO public.organizations (sector_id, name, type, created_at, updated_at)
SELECT s.id, v.name, v.type, now(), now()
FROM (VALUES
    ('CENTRO', 'Junta de Vecinos Centro', 'junta_vecinos'),
    ('NORTE', 'Jardín Infantil Los Aromos', 'jardin_infantil'),
    ('SUR', 'Club Deportivo Sur', 'otra')
) AS v(sector_code, name, type)
JOIN public.sectors s ON s.code = v.sector_code;

-- Puntos de entrega
INSERT INTO public.delivery_points (sector_id, code, name, address, created_at, updated_at)
SELECT s.id, v.code, v.name, v.address, now(), now()
FROM (VALUES
    ('CENTRO', 'P-CENTRO', 'Sede vecinal Centro', 'Avenida Principal 100'),
    ('NORTE', 'P-NORTE', 'Gimnasio municipal Norte', 'Calle Los Aromos 250'),
    ('SUR', 'P-SUR', 'Escuela Básica Sur', 'Pasaje Las Rosas 45')
) AS v(sector_code, code, name, address)
JOIN public.sectors s ON s.code = v.sector_code;

-- Campaña abierta
INSERT INTO public.campaigns (name, year, starts_on, ends_on, status, description, created_at, updated_at)
VALUES ('Navidad Solidaria 2026', 2026, DATE '2026-12-01', DATE '2026-12-24', 'open',
        'Campaña municipal de entrega de juguetes para niños y niñas de 1 a 10 años.', now(), now());

-- Fecha y horario de entrega de cada punto para la campaña
INSERT INTO public.delivery_schedules (campaign_id, delivery_point_id, delivery_date, starts_at, ends_at, created_at, updated_at)
SELECT c.id, p.id, v.delivery_date, v.starts_at, v.ends_at, now(), now()
FROM (VALUES
    ('P-CENTRO', DATE '2026-12-20', TIME '10:00', TIME '14:00'),
    ('P-NORTE', DATE '2026-12-21', TIME '10:00', TIME '13:00'),
    ('P-SUR', DATE '2026-12-22', TIME '15:00', TIME '19:00')
) AS v(point_code, delivery_date, starts_at, ends_at)
JOIN public.delivery_points p ON p.code = v.point_code
JOIN public.campaigns c ON c.name = 'Navidad Solidaria 2026';

-- Catálogo de juguetes
INSERT INTO public.toy_categories (name, description, created_at, updated_at) VALUES
    ('Construcción', 'Bloques y juegos de armar', now(), now()),
    ('Muñecas y figuras', 'Muñecas, peluches y figuras', now(), now()),
    ('Deportes', 'Pelotas y juegos al aire libre', now(), now()),
    ('Juegos de mesa', 'Rompecabezas y juegos de mesa', now(), now());

INSERT INTO public.toys (toy_category_id, sku, name, recommended_age_min, recommended_age_max, recommended_sex, unit_cost, created_at, updated_at)
SELECT k.id, v.sku, v.name, v.age_min, v.age_max, 'unisex', v.unit_cost, now(), now()
FROM (VALUES
    ('Construcción', 'BLOQ-01', 'Set de bloques', 3, 8, 8990.00),
    ('Muñecas y figuras', 'MUN-01', 'Muñeca de trapo', 1, 6, 6990.00),
    ('Deportes', 'PEL-01', 'Pelota de fútbol', 5, 10, 4990.00),
    ('Juegos de mesa', 'ROMP-01', 'Rompecabezas de 48 piezas', 4, 9, 3990.00)
) AS v(category, sku, name, age_min, age_max, unit_cost)
JOIN public.toy_categories k ON k.name = v.category;

-- Existencias: bodega central (sin punto) y unidades distribuidas a cada punto
INSERT INTO public.inventory_balances (toy_id, delivery_point_id, on_hand_quantity, reserved_quantity, minimum_quantity, created_at, updated_at)
SELECT t.id, p.id, v.on_hand, 0, v.minimum, now(), now()
FROM (VALUES
    ('BLOQ-01', NULL, 20, 5), ('BLOQ-01', 'P-CENTRO', 10, 2), ('BLOQ-01', 'P-NORTE', 8, 2),
    ('MUN-01', NULL, 15, 5), ('MUN-01', 'P-CENTRO', 6, 1), ('MUN-01', 'P-SUR', 6, 1),
    ('PEL-01', NULL, 25, 5), ('PEL-01', 'P-NORTE', 10, 2), ('PEL-01', 'P-SUR', 10, 2),
    ('ROMP-01', NULL, 12, 3), ('ROMP-01', 'P-CENTRO', 5, 1)
) AS v(sku, point_code, on_hand, minimum)
JOIN public.toys t ON t.sku = v.sku
LEFT JOIN public.delivery_points p ON p.code = v.point_code;

-- Beneficiarios ficticios (sin RUT)
INSERT INTO public.children (first_name, last_name, second_last_name, birth_date, sex, sector_id, created_at, updated_at)
SELECT v.first_name, v.last_name, v.second_last_name, v.birth_date, v.sex, s.id, now(), now()
FROM (VALUES
    ('Tomás', 'Prueba', 'Uno', DATE '2019-05-10', 'M', 'CENTRO'),
    ('Valentina', 'Prueba', 'Dos', DATE '2021-08-22', 'F', 'CENTRO'),
    ('Benjamín', 'Prueba', 'Tres', DATE '2017-02-03', 'M', 'NORTE'),
    ('Isidora', 'Prueba', 'Cuatro', DATE '2022-11-15', 'F', 'NORTE'),
    ('Agustín', 'Prueba', 'Cinco', DATE '2018-07-30', 'M', 'SUR'),
    ('Florencia', 'Prueba', 'Seis', DATE '2020-03-09', 'F', 'SUR')
) AS v(first_name, last_name, second_last_name, birth_date, sex, sector_code)
JOIN public.sectors s ON s.code = v.sector_code;

-- Inscripciones en la campaña, una por beneficiario, en el punto y la organización de su sector
INSERT INTO public.campaign_registrations
    (campaign_id, child_id, delivery_point_id, organization_id, sequence_number, code, age_reference_on, validation_status, created_at, updated_at)
SELECT c.id, b.id, p.id, o.id, v.seq, 'NAV-2026-' || lpad(v.seq::text, 6, '0'), c.starts_on, v.validation, now(), now()
FROM (VALUES
    (1, 'Tomás', 'Uno', 'P-CENTRO', 'Junta de Vecinos Centro', 'validated'),
    (2, 'Valentina', 'Dos', 'P-CENTRO', 'Junta de Vecinos Centro', 'pending'),
    (3, 'Benjamín', 'Tres', 'P-NORTE', 'Jardín Infantil Los Aromos', 'validated'),
    (4, 'Isidora', 'Cuatro', 'P-NORTE', 'Jardín Infantil Los Aromos', 'pending'),
    (5, 'Agustín', 'Cinco', 'P-SUR', 'Club Deportivo Sur', 'validated'),
    (6, 'Florencia', 'Seis', 'P-SUR', 'Club Deportivo Sur', 'observed')
) AS v(seq, first_name, second_last_name, point_code, organization, validation)
JOIN public.campaigns c ON c.name = 'Navidad Solidaria 2026'
JOIN public.children b ON b.first_name = v.first_name AND b.second_last_name = v.second_last_name
JOIN public.delivery_points p ON p.code = v.point_code
JOIN public.organizations o ON o.name = v.organization;

-- El contador de códigos continúa desde la última inscripción cargada
INSERT INTO public.campaign_code_counters (campaign_id, last_number, created_at, updated_at)
SELECT c.id, 6, now(), now() FROM public.campaigns c WHERE c.name = 'Navidad Solidaria 2026';
