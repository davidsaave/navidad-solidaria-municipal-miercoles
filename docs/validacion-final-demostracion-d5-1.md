# D5.1 — Validación final de la demostración

Validación del 26 de noviembre de 2026 con un costo adicional de **$0 CLP**. Los ensayos reutilizaron PostgreSQL 17, PHP, Node y Chrome locales.

## Regresión y calidad

| Verificación | Resultado |
| --- | --- |
| Migraciones | 28 migraciones y 41 tablas verificadas en PostgreSQL 17 desechable. Se cotejaron identificador de clúster, directorio de datos, escucha en loopback, puerto 56457, base y rol SQL efectivo antes de migrar. Laravel confirmó su destino sin URL de conexión. |
| PHPUnit 12.5.44 | **128 pruebas y 1.713 aserciones aprobadas** en `navidad_d51_phpunit`. El informe D4.8.3 registra 129 pruebas y 1.735 aserciones. La corrida actual tiene una prueba y 22 aserciones menos. Los agregados del informe anterior no permiten atribuir la diferencia a una prueba concreta. |
| Chrome C1–C5 | C1, C3, C4 y C5 finalizaron con código 0. C2 pasó los escenarios principales de catálogo e inventario y falló al registrar un movimiento en la comprobación por rol. La repetición mostró que el punto seguía seleccionado, el campo de juguete quedó vacío y el botón estuvo deshabilitado. Queda pendiente determinar por qué se pierde la selección y corregir el problema con autorización. |
| Demostración y panel administrativo | 115 comprobaciones HTTP de recorrido, cuentas y permisos. Chrome pasó 49 comprobaciones en 23 vistas a 1440×1000 y 390×844, incluidas las vistas administrativas de usuarios, roles y auditoría. Los datos modificados pertenecían a una restauración desechable. |
| Pint, Oxlint, TypeScript y build | Pint aprobó aplicación, configuración, rutas y migraciones. Oxlint, `tsc -b` y el build de React con Vite finalizaron con código 0. |

En PHPUnit y Chrome se adaptaron las guardas de base, rol y puerto en copias temporales. El primer intento de PHPUnit se detuvo por un error de sintaxis introducido en la copia de las guardas. Otro intento registró 63 fallos al heredar la configuración de autenticación de la demostración. La corrida final usó un entorno de proceso limpio y la base verificada. En Chrome se cargó el catálogo de roles antes de ejecutar C1–C5. [Referencia D4.8.3](validacion-costo-cero-d4-8-3.md)

### Diagnóstico de SQLite

La migración del 19 de noviembre crea `purchase_item_vat_check` solo en PostgreSQL. La del 22 de noviembre espera esa restricción y ejecuta `ALTER TABLE … DROP CONSTRAINT` y SQL específico de PostgreSQL. Con SQLite, la inicialización de la suite de base de datos falló en ese punto. Los 118 errores de D5 se atribuyen a ejecutar esa cadena en un motor incompatible. La misma cadena se aplicó en PostgreSQL y la suite actual pasó. Las migraciones se conservaron.

## Apertura, detención y persistencia

Dos ciclos con `Start.ps1` en modalidad normal abrieron Chrome con el perfil D5 y pusieron PostgreSQL, Laravel y React en escucha exclusiva sobre `127.0.0.1`. La aplicación respondió en el puerto 5175. `Stop.ps1` liberó los tres puertos de la aplicación y dejó en ejecución un proceso Node ajeno usado como control. Se verificó el inicio de sesión de la cuenta administradora local y el acceso al dashboard con la campaña abierta.

| Indicador | Antes | Después |
| --- | ---: | ---: |
| Tablas / migraciones | 41 / 28 | 41 / 28 |
| Inscripciones / asignaciones | 100 / 70 | 100 / 70 |
| Entregas efectivas / anuladas | 40 / 1 | 40 / 1 |
| Unidades físicas / reservadas / disponibles | 110 / 30 / 80 | 110 / 30 / 80 |
| Diferencias de IVA | 0 | 0 |

El alta de una cuenta administradora local durante una solicitud posterior quedó registrada, con aprobación individual. En el último cotejo había 10 cuentas, 9 aprobaciones y 584 eventos de auditoría. La base persistente se conservó y el ensayo de restablecimiento se realizó en otra instalación.

## Restablecimiento desechable

Se inicializó `navidad_d51_reset` en PostgreSQL 17, puerto 56458, con identidad de instalación, rol, directorio, credenciales y expediente propios. Se probó la lógica de `Reset.ps1` en una copia con las rutas y puertos ajustados y con dos respuestas al aviso interactivo. Cancelar dejó PostgreSQL detenido. La guarda rechazó los tres nombres de bases protegidas probados. Confirmar restauró los datos sintéticos, retiró el marcador de prueba y dejó la misma fotografía de datos e inventario que antes del cambio. El recorrido posterior pasó 115 comprobaciones HTTP, incluido el acceso con las ocho cuentas.

Se compararon los hashes de los archivos del diario, la política de confianza, las credenciales protegidas y la identidad del clúster antes y después del restablecimiento. La conciliación del diario con PostgreSQL devolvió un expediente `confirmed`. D5 tiene una política local de confianza. El testigo monotónico independiente descrito en D4.8.3 pertenece al prototipo de aquella etapa y quedó fuera de este ensayo. El restablecimiento no restauró conjuntamente archivos de confianza y PostgreSQL.

## Credenciales y alcance

Las contraseñas y claves de ejecución se almacenan con DPAPI fuera del repositorio, en un directorio con ACL protegida. No se encontraron valores coincidentes en la revisión de 358 rutas versionables, incluida una comprobación de la nueva cuenta local. `Account.ps1` en modo lista presentó únicamente correos y roles. Su modo contraseña exige confirmación, usa el portapapeles y retira el valor si sigue allí al vencer el plazo. El auxiliar de inicialización genera la clave de firma efímera en memoria y conserva la clave pública en la política local.

`.gitignore` excluye archivos de entorno y extensiones como `.pem` y `.key`. Quedó pendiente una regla específica para `.dpapi`; dichos archivos se guardan en el perfil de Windows, fuera del repositorio. Las conexiones verificadas fueron locales y se conservaron `backend/.env` y las bases protegidas. El cierre dejó detenidos los entornos de prueba y preservó los servicios de la demostración solicitados para acceso local. No se iniciaron trabajos de D6.


El [informe de cierre D5.2](cierre-demostracion-d5-2.md) documenta la corrección de C2, la diferencia de PHPUnit y la prueba desechable del testigo monotónico.
