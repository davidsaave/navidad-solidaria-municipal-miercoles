# D6.2 — Creación de usuarios y credenciales

## Diagnóstico

El formulario anterior enviaba nombre, correo y roles. El servicio generaba una contraseña aleatoria y creaba la cuenta activa. El controlador enviaba un enlace de recuperación, que dependía del correo disponible. La prueba anterior en una restauración desechable aceptó un alta sintética sin contraseña. También se revisó la aprobación individual. El controlador exigía un rol general, aunque el servicio admite una cuenta de portal cuya identidad tiene una lista de roles vacía.

## Corrección

El alta exige contraseña y confirmación en React y Laravel. Se reutiliza la política de 12 caracteres, letras y números. Se admiten frases con espacios y se valida el límite de 72 bytes de bcrypt. Laravel genera el hash explícitamente y el cast del modelo conserva el hash generado. Una prueba verifica que una entrada con apariencia de hash se procesa como contraseña. La API no devuelve contraseña ni hash y la auditoría registra el alta y los permisos sin credenciales. La creación, los roles y los permisos de postulación se guardan en una transacción. La restricción única de correo y el bloqueo de envío del formulario evitan duplicados. El restablecimiento existente conserva su mecanismo de invalidación de sesiones.

La cuenta se crea inactiva y requiere revisión individual. El formulario ofrece la aprobación con referencia y vigencia a un administrador autorizado. El servicio conserva su verificación de identidad y roles, incluso para cuentas sin rol general. La activación sigue siendo una acción separada. La edición de nombre, correo, roles y permisos conserva el hash existente.

## Crear y habilitar

1. Abre **Usuarios** y elige **Crear usuario**.
2. Completa nombre, correo, contraseña, confirmación y accesos autorizados. Una cuenta limitada al portal puede quedar sin rol general y recibir los permisos individuales necesarios.
3. Guarda. Revisa la cuenta que aparece sin acceso. Confirma identidad y accesos, ingresa la referencia y su fecha de vigencia y selecciona **Registrar aprobación**.
4. Selecciona **Activar** en el listado. Comprueba el estado **Habilitado** y entrega la clave inicial a través de un canal institucional autorizado.
5. La persona inicia sesión con su correo y contraseña. La interfaz se selecciona según sus permisos efectivos.

Capturas con campos de credenciales vacíos. [Escritorio](capturas/d6-2/creacion-escritorio.png) · [Móvil](capturas/d6-2/creacion-movil.png)

## Verificación

- PHPUnit completo en PostgreSQL 17 desechable aprobó 134 pruebas y 1.893 aserciones, tres pruebas y 74 aserciones adicionales respecto de D6.1.
- Chrome D6.2 aprobó el ciclo administrador–funcionario en escritorio y móvil. Incluyó el control de visibilidad, el doble envío, la aprobación, la activación, el portal, la denegación HTTP 403 de administración y el cierre de sesión.
- Chrome C1–C5, D5.3 y D5.4 aprobaron, incluidas las ocho combinaciones de permisos. Pint, Oxlint, TypeScript y el build pasaron. Vite mantuvo su aviso de tamaño para el archivo JavaScript minificado.
- Validate.ps1 aprobó 130 comprobaciones de las ocho cuentas originales, 51 del panel, siete visuales del portal y 82 HTTP. La huella de inventario permaneció igual.
- La demostración arrancó con 42 tablas y 29 migraciones en http://127.0.0.1:5175/login. Los ensayos de escritura se ejecutaron sobre copias desechables.

## Primer inicio y alcance

El cambio obligatorio en el primer inicio sigue pendiente. El restablecimiento existente permite cambiar la contraseña e invalida sesiones, pero no almacena un estado de cambio pendiente. Para exigirlo sería necesario definir un estado persistente, limitar el acceso durante ese estado y validar el nuevo flujo de autenticación. Su implementación requiere una autorización distinta.

## Archivos y entrega

- backend/app/Http/Controllers/Api/UserController.php y backend/app/Services/AdminUserManager.php.
- frontend/src/admin/AdminUsersPage.tsx.
- backend/tests/Feature/UserAdministrationTest.php, frontend/tests/d62-browser.mjs y scripts/demo/Validate.mjs.
- Este informe, README, dos capturas y [manual de usuario](manual-usuario.md) con su [PDF](manual-usuario.pdf).

El paquete actualizado está en entrega-d6.2/Navidad-Solidaria-Municipal-D6.2.zip. Su SHA-256 y el inventario están junto al ZIP. Los paquetes D6 y D6.1 se conservaron. Costo adicional de **$0 CLP**.
