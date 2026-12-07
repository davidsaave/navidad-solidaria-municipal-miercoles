-- Lee del catálogo de PostgreSQL las tablas, columnas, restricciones e índices únicos
-- del esquema public y los devuelve como un único documento JSON.
with cols as (
    select c.relname as tbl, a.attnum, a.attname as col,
           format_type(a.atttypid, a.atttypmod) as typ, a.attnotnull as nn
    from pg_class c
    join pg_namespace n on n.oid = c.relnamespace
    join pg_attribute a on a.attrelid = c.oid
    where n.nspname = 'public' and c.relkind = 'r' and a.attnum > 0 and not a.attisdropped
)
select json_build_object(
    'tables', (
        select json_agg(json_build_object('name', tbl, 'columns', cs) order by tbl)
        from (
            select tbl, json_agg(json_build_object('name', col, 'type', typ, 'notnull', nn) order by attnum) as cs
            from cols group by tbl
        ) t
    ),
    'constraints', (
        select json_agg(json_build_object(
            'table', c.conrelid::regclass::text,
            'name', c.conname,
            'type', c.contype,
            'columns', (select json_agg(a.attname order by k.i)
                        from unnest(c.conkey) with ordinality k(n, i)
                        join pg_attribute a on a.attrelid = c.conrelid and a.attnum = k.n),
            'ref_table', case when c.contype = 'f' then c.confrelid::regclass::text end,
            'ref_columns', case when c.contype = 'f' then
                        (select json_agg(a.attname order by k.i)
                         from unnest(c.confkey) with ordinality k(n, i)
                         join pg_attribute a on a.attrelid = c.confrelid and a.attnum = k.n) end,
            'on_delete', case when c.contype = 'f' then c.confdeltype::text end,
            'definition', pg_get_constraintdef(c.oid)
        ) order by c.conrelid::regclass::text, c.conname)
        from pg_constraint c
        where c.connamespace = 'public'::regnamespace and c.contype in ('p', 'f', 'u', 'c')
    ),
    'unique_indexes', (
        select json_agg(json_build_object(
            'table', i.indrelid::regclass::text,
            'name', ci.relname,
            'columns', (select json_agg(a.attname order by k.i)
                        from unnest(i.indkey::int2[]) with ordinality k(n, i)
                        join pg_attribute a on a.attrelid = i.indrelid and a.attnum = k.n),
            'partial', i.indpred is not null,
            'expression', i.indexprs is not null,
            'definition', pg_get_indexdef(i.indexrelid)
        ) order by ci.relname)
        from pg_index i
        join pg_class ci on ci.oid = i.indexrelid
        join pg_class ct on ct.oid = i.indrelid
        where ct.relnamespace = 'public'::regnamespace and i.indisunique and not i.indisprimary
    )
);
