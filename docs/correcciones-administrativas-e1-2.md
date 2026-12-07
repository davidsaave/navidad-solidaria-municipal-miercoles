# E1.2 — Correcciones administrativas y de Abastecimiento

Tecnologías utilizadas: Laravel 13, PHP, PostgreSQL 17, React 19, TypeScript, Bootstrap, Lucide y Chrome. Se conservaron las dependencias del proyecto.

## Abastecimiento

En la demostración se verificaron las migraciones E1 de categoría y bodega opcionales y la coincidencia de la huella del controlador con el código fuente. La reproducción anterior a la corrección usó una copia de la demostración con 29 juguetes. Chrome no encontró el alta en la lista. PostgreSQL confirmó que el juguete tenía tres unidades en Bodega central y un movimiento. El formulario recargaba la página anterior, aunque el orden alfabético colocaba el juguete recién agregado en otra página.

La API devuelve la página del nuevo juguete en el listado estándar. React abre esa página tras el éxito, conserva los tres campos y mantiene la transacción que crea el juguete y las existencias. Un error preserva los campos. Las notificaciones indican nombre y cantidad, usan iconos y pueden cerrarse. Ante un SKU duplicado, el formulario ofrece reponer el juguete existente.

## Administración

- El borrado lógico exige rol Administrador y permiso de desactivación. Un bloqueo sobre el rol de Administrador serializa la comprobación de continuidad. Se protege la cuenta propia y el último acceso administrativo. La cuenta retirada conserva su fila y relaciones históricas. El ingreso, la edición, la reactivación, el restablecimiento y la recuperación de esa cuenta quedan bloqueados. Se invalidan las sesiones y se registra el evento de auditoría.
- Las aprobaciones ordinarias nuevas aceptan Referencia nula. Los registros previos conservan su valor. La aprobación sigue ligada a la identidad, los roles, una persona administradora distinta y la vigencia. La activación continúa siendo separada. Las autorizaciones institucionales firmadas mantienen sus mecanismos.
- El alta deshabilita el envío mientras se procesa, conserva el formulario ante errores y lo limpia tras recibir confirmación de Laravel. El listado se actualiza y ofrece revisar la aprobación del nuevo usuario.

## Validaciones ejecutadas

| Comprobación | Resultado |
| --- | --- |
| PHPUnit completo en PostgreSQL desechable | 140 pruebas y 1.718 aserciones aprobadas. |
| Abastecimiento | Paginación, alta, duplicado, cantidad cero y negativa, movimiento, reversión ante fallo simulado y reposición de un agotado. |
| Eliminación y aprobación | Protección de cuenta propia, autorización directa, bloqueo del ingreso y de una sesión previa, conservación de historial, auditoría y aprobación con referencia nula. |
| Chrome real y revisión SQL | Alta, error de SKU duplicado con formulario conservado, reposición, confirmación al crear usuario, aprobación sin referencia y eliminación con diálogo. Tras doble envío y reposición, PostgreSQL verificó cinco unidades y dos movimientos. Verificó también una cuenta retirada con aprobación sin referencia. |
| Diseño | Capturas de escritorio, tablet y móvil con datos sintéticos. |
| Pint, Oxlint, TypeScript y build | Aprobados. |

Capturas: [Alta de juguete](capturas/e1-2/juguete-agregado.png), [SKU duplicado en móvil](capturas/e1-2/juguete-error-movil.png), [Reposición](capturas/e1-2/juguete-repuesto.png), [Alta de usuario en tablet](capturas/e1-2/usuario-creado-tablet.png), [Confirmar eliminación](capturas/e1-2/usuario-confirmar-eliminacion.png) y [Eliminación confirmada](capturas/e1-2/usuario-eliminado.png).

## Demostración y límites

E1.2 está disponible en http://127.0.0.1:5176/login en una base desechable. Puede usarse el Administrador local copiado de la demostración. La demostración persistente sigue en E1.1 en el puerto 5175. Su frontend se fijó al paquete E1.1 verificado para mantenerlo compatible con la API persistente. La migración nueva requiere autorización independiente para cualquier entorno persistente. La base histórica y backend/.env permanecieron intactos.

## Archivos modificados

- `backend/app/Http/Controllers/Api/AuthController.php`
- `backend/app/Http/Controllers/Api/ToyCatalogController.php`
- `backend/app/Http/Controllers/Api/UserController.php`
- `backend/app/Models/User.php`
- `backend/app/Services/AdminUserManager.php`
- `backend/app/Services/InstitutionalAdministration.php`
- `backend/app/Support/ActivityEventCatalog.php`
- `backend/database/migrations/2026_11_29_000003_support_user_retirement_and_optional_activation_reference.php`
- `backend/routes/api.php`
- `backend/tests/Feature/InventoryApiTest.php`
- `backend/tests/Feature/UserAdministrationTest.php`
- `docs/capturas/e1-2/administrador-escritorio.png`
- `docs/capturas/e1-2/encargado-tablet.png`
- `docs/capturas/e1-2/entregador-movil.png`
- `docs/capturas/e1-2/juguete-agregado.png`
- `docs/capturas/e1-2/juguete-error.png`
- `docs/capturas/e1-2/juguete-error-movil.png`
- `docs/capturas/e1-2/juguete-repuesto.png`
- `docs/capturas/e1-2/usuario-confirmar-eliminacion.png`
- `docs/capturas/e1-2/usuario-creado.png`
- `docs/capturas/e1-2/usuario-creado-tablet.png`
- `docs/capturas/e1-2/usuario-eliminado.png`
- `docs/correcciones-administrativas-e1-2.md`
- `docs/manual-usuario.md`
- `frontend/src/admin/AdminUsersPage.tsx`
- `frontend/src/inventory/InventoryControls.tsx`
- `frontend/src/inventory/OperationalStockPage.tsx`
- `frontend/src/lib/api.ts`
- `frontend/tests/e1-browser.mjs`
- `scripts/demo/Start.ps1`
