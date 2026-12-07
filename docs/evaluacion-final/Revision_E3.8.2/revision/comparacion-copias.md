# Comparación no destructiva E3.8.1

Documents es la ubicación principal declarada. Se compararon hashes SHA-256 de archivos elegibles por ruta relativa, excluyendo dependencias instaladas, cache, almacenamiento de aplicación y archivos de configuración local protegidos.

| Área | Idénticos | Distintos | Solo Documents | Solo Escritorio |
| --- | ---: | ---: | ---: | ---: |
| Backend | 80 | 37 | 26 | 0 |
| Dependencias | 2 | 3 | 0 | 0 |
| Documentación técnica | 4 | 9 | 116 | 0 |
| Evidencias académicas | 0 | 0 | 104 | 2 |
| Frontend | 26 | 15 | 18 | 0 |
| Gobernanza | 2 | 1 | 0 | 0 |
| Migraciones | 27 | 0 | 8 | 0 |
| Pruebas | 16 | 12 | 13 | 0 |
| Scripts | 0 | 0 | 10 | 0 |

Documents contiene el código de planificación, rendición y validación municipal, las ampliaciones del flujo y los scripts de demostración vinculados al borrador E3.8. El Escritorio contiene la pauta, el Word inicial y los productos de revisión E3.8 creados posteriormente. Se conserva Documents como fuente del código académico. Los productos de revisión del Escritorio son insumos documentales.

Los archivos compartidos con contenido distinto se mantienen identificados en el inventario. Toda incorporación futura de código exclusivo del Escritorio requiere una revisión de cambios archivo por archivo y pruebas aisladas. Los archivos de seguridad, datos, respaldos y credenciales quedan fuera de la consolidación automática.

- `backend/app/Services/MunicipalAccountability.php` · Solo Documents.

- `AGENTS.md` · Distinto.

- `backend/composer.lock` · Distinto.

- `frontend/package-lock.json` · Distinto.

## Git y consolidación

Ambos directorios informaron la rama `master` sin un `HEAD` válido y sin remotos configurados. Los cambios observados corresponden a archivos sin seguimiento. No hay un historial existente que permita atribuir autoría por commit.

El `AGENTS.md` de Documents añade reglas de presupuesto cero y alcance operativo. Mantener esas reglas en la ubicación principal. Los 27 archivos de migración compartidos tienen hashes idénticos. Las ocho migraciones adicionales, la rendición y los lockfiles de Documents se mantienen juntos como una unidad de versión. La consolidación realizada consiste en seleccionar Documents como fuente y preparar artefactos académicos versionados por nombre. Las dos carpetas de trabajo y sus componentes de seguridad se conservan.
