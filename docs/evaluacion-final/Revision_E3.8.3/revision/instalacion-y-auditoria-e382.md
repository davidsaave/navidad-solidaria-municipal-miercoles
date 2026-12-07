# Instalación limpia y auditoría de dependencias E3.8.2

Se extrajo el ZIP técnico E3.8.1 en una carpeta vacía de Documents. Los registros oficiales npm y Packagist respondieron HTTP 200 en el proceso autorizado. Composer y npm instalaron las versiones fijadas usando archivos del lockfile y las distribuciones referenciadas por sus registros. Se deshabilitaron los scripts de instalación durante la verificación y se ejecutó la compilación por separado. Los hashes de los lockfiles se conservaron.

| Comprobación | Resultado |
| --- | --- |
| npm ci desde extracción limpia | 107 paquetes instalados con los archivos fijados por el lockfile. |
| Composer install desde extracción limpia | Instalación completada. La repetición de confirmación terminó con código 0. |
| Compilación con dependencias descargadas | TypeScript y Vite terminaron con código 0. Vite mantiene el aviso por un fragmento superior a 500 kB. |
| Laravel desde instalación limpia | 94 rutas API enumeradas en consola con parámetros de proceso aislados. |
| Pint, Oxlint y compilación en la extracción de pruebas | Código 0 en las tres comprobaciones. |
| npm audit | Código 0 y ningún aviso informado por el registro en la fecha de la revisión. |
| composer audit --locked | Código 1 y un aviso de severidad alta para laravel/framework. |

Composer informó CVE-2026-142610 (GHSA-c25c-x5r7-2v5m). El aviso describe consumo excesivo de recursos en la validación numérica ante exponentes extremos. Laravel 13.43.0 está en el rango afectado y la rama 13.x incorpora el arreglo desde 13.44.1. El impacto a revisar en el proyecto es disponibilidad en rutas que ponen valores numéricos bajo validación. El salto reportado corresponde a una actualización menor dentro de Laravel 13. Su aplicación requiere verificar el lockfile, los paquetes vinculados y la suite en un ensayo separado. El código y las versiones fijadas permanecieron intactos.
