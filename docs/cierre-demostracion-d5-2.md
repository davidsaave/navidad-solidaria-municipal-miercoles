# D5.2 — Corrección y cierre de la demostración

Validación del 26 de noviembre de 2026 en la copia de Documents. Costo adicional de **$0 CLP**.

## C2 y corrección

Antes del cambio, Chrome C2 reprodujo «Control no disponible: Registrar movimiento» durante la comprobación por rol. El arnés hacía clic en «Movimientos e historial» y buscaba de inmediato los selectores. Existencias y Movimientos usan los mismos identificadores para juguete y punto. React podía seguir mostrando Existencias cuando el arnés encontraba y cambiaba el primer selector. Al montarse Movimientos, el formulario anterior se descartaba. El segundo selector podía cambiar ya en la vista nueva y el botón quedaba deshabilitado por faltar un juguete.

El caso espera la ruta `/inventory/movements`, el campo de operación y ambas opciones antes de seleccionar juguete y punto en una sola evaluación. Después comprueba que ambas selecciones se mantengan y que el botón se habilite por la validación normal. Se comprobó que la implementación anterior de React conserva ambas selecciones cuando Movimientos está montado. Se retiró el cambio provisional de la aplicación. La corrección quedó en el auxiliar y conserva los permisos, stock, auditoría y reglas del formulario. Las esperas comprueban condiciones observables.

## Resultados

| Verificación | Resultado |
| --- | --- |
| Chrome C2 antes de la corrección | Fallo reproducido en el botón de registro durante la comprobación por rol. |
| Chrome C2 después de la corrección | Tres corridas consecutivas finalizaron con código 0 con el código funcional original. Incluyeron el caso nuevo de selección rápida, la navegación por rol y el recorrido móvil. |
| Respuestas fuera de orden | Una prueba aislada en Chrome completó una respuesta anterior después de la nueva. El resultado visible y las selecciones se conservaron a 1440 × 1000 y 390 × 844. La solicitud anterior ya estaba cancelada cuando se completó su promesa. |
| Inventario en escritorio y móvil | Pasaron selección de juguete y punto, entradas, salidas y ajustes, motivo obligatorio, rechazo por stock insuficiente, conservación de selección, saldos, confirmaciones y prevención de doble envío a 1440 × 1000 y 390 × 844. C2 verificó además los permisos de cuatro roles. |
| Chrome C1, C3, C4 y C5 | C1, C3, C4 y C5 finalizaron con código 0 en la corrida final. |
| PHPUnit en PostgreSQL 17 | **128 pruebas y 1.713 aserciones aprobadas**. El JUnit incluye los 11 casos de `PostgresConcurrencyTest`. |
| Panel administrativo y recorrido de demostración | 115 comprobaciones HTTP, incluidas ocho cuentas, permisos, entrega, saldo y exportaciones. Chrome aprobó 49 comprobaciones en 23 vistas en escritorio y móvil, incluidas usuarios, roles y auditoría. La prueba operó sobre una restauración desechable. |
| Pint, Oxlint, TypeScript y React | Pint, Oxlint, `tsc -b` y el build con Vite finalizaron con código 0. |

### Diferencia de PHPUnit

Se compararon el JUnit histórico de D4.8.3 y el JUnit recién generado para D5.2. Ambos se ejecutaron con las suites Unit y Feature, en copias temporales con guardas ajustadas al PostgreSQL desechable. El único delta por método fue `Tests\Feature\InstitutionalAdministrationTest::test_d473_operational_lifecycle`, con una ejecución y 22 aserciones en el JUnit de D4.8.3 y ninguna ejecución en la suite actual. El método estaba en la copia temporal histórica. Los demás métodos conservaron los mismos recuentos de casos y aserciones. La copia temporal histórica que se conservó contiene la versión ampliada del método. Ejecutada separadamente en PostgreSQL 17, pasó **1 prueba y 31 aserciones**. Las 22 aserciones del registro original corresponden a la versión que ejecutó la suite histórica. [Referencia D4.8.3](validacion-costo-cero-d4-8-3.md)

## Restauración y testigo monotónico

Se reprodujo el prototipo local de D4.8.3 en un clúster nuevo, con una instalación sintética, claves efímeras y diario y testigo fuera de los volcados PostgreSQL. El arnés verificó el avance del testigo, rechazó la política antigua aún firmada, una posición adelantada, las firmas alteradas y la ausencia del testigo.

En una copia restaurada desde el volcado posterior al consumo, el expediente se rechazó y la conciliación devolvió `confirmed`. En otra copia restaurada desde el volcado previo, el mismo expediente se rechazó y la conciliación devolvió `reserved_without_commit`. El arnés comprobó la auditoría correspondiente. Los hashes del diario y del testigo se conservaron durante ambas restauraciones. El modo de retroceso conjunto quedó bloqueado en el arnés de D5.2. El ensayo simula separación en un equipo local. La custodia independiente y las garantías de producción institucional siguen pendientes. [Alcance institucional D4.8](infraestructura-institucional-d4-8.md)

## Demostración persistente

El cotejo de solo lectura antes y después devolvió los mismos agregados. Se comprobaron **41 tablas y 28 migraciones**, 100 inscripciones, 70 asignaciones, 40 entregas efectivas y una anulada, 110 unidades físicas, 30 reservadas y 80 disponibles, y cero diferencias en el IVA. Se verificó que las ocho cuentas originales seguían presentes dentro de las diez cuentas existentes.

Las validaciones con escrituras se ejecutaron en instalaciones desechables con identidad verificada. Se conservaron las contraseñas, `backend/.env` y las bases protegidas. Los servicios de prueba se detuvieron al finalizar. La demostración persistente conservó sus servicios para el acceso local.

## Archivos afectados

- `frontend/tests/c2-browser.mjs` cubre los cambios rápidos de ambos selectores.
- Este informe, `README.md`, la guía D5 y el informe D5.1 registran el cierre técnico.
