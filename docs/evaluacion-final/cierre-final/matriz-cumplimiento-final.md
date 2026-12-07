# Matriz de cumplimiento TIHI43 — cierre final

Cotejo con la pauta oficial de la Evaluación Sumativa N.º 4 (Proyecto Integrado TIHI43). Los máximos provienen de la pauta. El estado describe el respaldo disponible al 7 de diciembre de 2026; el puntaje lo asigna el docente.

| N.º | Indicador | Máx. | Estado | Evidencia o requisito pendiente |
| ---: | --- | ---: | --- | --- |
| 1 | Archivo único comprimido en AAI | 3 | Preparado | `entrega-final/EntregaFinal_Saavedra_Castro_TIHI43.zip` con `01_Sistema` (incluido `enlace_github.txt`) y `02_Informe_Final`. El grupo no tiene número, por lo que el nombre usa los apellidos. Falta la carga en AAI por el equipo. |
| 2 | Enlace a repositorio GitHub | 5 | Publicado | Repositorio público `https://github.com/davidsaave/navidad-solidaria-municipal-miercoles`, rama `master`. `.gitignore` reforzado (bóveda, DPAPI, CA, volcados, laboratorios, registros E6) y revisión de secretos en todo el historial antes de publicar. El docente puede verlo sin invitación. |
| 3 | Proyecto comprimido | 7 | Preparado | `Navidad-Solidaria-Municipal.zip`: 335 archivos, 624 KB, solo plantillas `.env.example`. Incluye backend, frontend, Docker, `deploy/` y scripts de prueba. |
| 4 | Modelo de datos adjunto | 5 | Verificado | Las 35 migraciones son idénticas a las de E3.8.3; se conserva el modelo de 17 páginas (48 tablas, 88 FK). |
| 5 | Script de base de datos | 5 | Verificado | `Base_de_datos.sql` de E3.8.3, ejecutado en base desechable; el esquema no cambió en el cierre. |
| 6 | Portada completa | 3 | Verificado | Integrantes (David Saavedra y Franco Castro) y fecha de entrega (9 de diciembre de 2026). Sin RUT ni número de grupo, por decisión del equipo. |
| 7 | Índice y organización formal | 3 | Actualizado | Índice manual con números de página recalculados tras el cierre; se agregó la Tabla 3. |
| 8 | Introducción | 3 | Disponible | Sin cambios. |
| 9 | Conclusión | 3 | Actualizada | Se agregó el resultado del diagnóstico de rendimiento y la simplificación de usuarios. |
| 10 | Bibliografía | 3 | Actualizada | APA; se agregaron PDO_PGSQL (PHP) y conexión a Supabase. |
| 11 | Modelo de datos (imagen y explicación) | 7 | Disponible | Sección 4.1. |
| 12 | Script de BD (imagen y explicación) | 7 | Disponible | Sección 4.2. |
| 13 | Códigos importantes | 8 | Disponible | Sección 4.3. |
| 14 | Pruebas de sistema | 8 | Verificado | PHPUnit en clúster desechable: 162 pruebas y 2.275 aserciones aprobadas. Recorrido Chrome: 60 comprobaciones aprobadas. Tabla 3 con tiempos antes y después contra Supabase. |
| 15 | Manual de usuario | 10 | Actualizado | Sección 4.5 para Administrador, Encargado y Entregador, con capturas nuevas de Inicio, Reportes y Usuarios en escritorio y móvil. |
| 16 | Operatividad y demostración | 12 | Parcial | Flujo completo verificado en local. Falta publicar en Render (autorización y cuenta del equipo) y la demostración presencial. |
| 17 | Dominio técnico y defensa | 8 | Pendiente | `guia-defensa.md` disponible fuera del ZIP. Se evalúa en la presentación. |
| | **Total** | **100** | | |

## Pruebas pendientes o bloqueadas

- **Entrega remota E6 en Supabase:** el intento previo respondió HTTP 422 y no creó entregas (0 registros en `deliveries`). Repetirla escribe una entrega real en Supabase y requiere autorización específica.
- **Interruptor Data API:** se revisa en el panel de Supabase; el conector disponible no lo informa.
- **Resistencia de 30 minutos:** sigue pendiente desde E3.8.
- **Despliegue en Render:** requiere cuenta del equipo y autorización.
