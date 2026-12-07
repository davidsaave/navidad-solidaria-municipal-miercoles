# Rediseño visual

La interfaz adopta una identidad municipal navideña con superficies blancas, fondo crema, verde bosque para navegación y dorado en detalles. La ilustración de regalos del acceso es vectorial. La tipografía usa Inter si está instalada y la pila del sistema como alternativa. Los iconos proceden de la dependencia Lucide existente.

| Uso | Color |
| --- | --- |
| Verde bosque | #164734 |
| Verde secundario | #267354 |
| Rojo navideño | #B52D3A |
| Dorado | #D4AD65 |
| Crema | #F7F5EF |
| Blanco | #FFFFFF |

## Cambios y accesibilidad

- El acceso conserva la autenticación actual y agrega mostrar u ocultar contraseña, indicador de envío y etiquetas visibles. La decoración vectorial queda fuera del árbol de accesibilidad.
- El panel agrupa la navegación, indica la ruta activa y ofrece controles para contraer el menú o abrirlo en pantallas pequeñas. El dashboard mantiene cifras y gráficos de la API y agrega atajos condicionados a los permisos actuales.
- Los estilos compartidos de formularios, tablas y paginación mejoran la lectura y mantienen el desplazamiento dentro de las tablas cuando hace falta. Las confirmaciones, validaciones y mensajes funcionales conservan sus mecanismos existentes.
- El portal conserva su layout separado, presenta solo las acciones permitidas, muestra el avance por pasos y diferencia estados con texto e iconos. Los permisos continúan aplicándose en Laravel. 
- La interfaz usa foco visible, controles nativos con teclado, estados de carga anunciados y preferencias de movimiento reducido. Los contrastes comprobados fueron 10,58:1 para blanco sobre bosque, 5,73:1 para blanco sobre verde secundario y 5,02:1 para dorado sobre bosque.

## Comparación visual

Las capturas de acceso previas se tomaron antes de editar. Las del panel y el portal anteriores provienen de los ensayos sintéticos D5. Las nuevas proceden de la restauración desechable del rediseño.

| Vista | Antes | Después |
| --- | --- | --- |
| Acceso escritorio | [Antes](capturas/d6-1/antes-acceso-escritorio.png) | [Después](capturas/d6-1/despues-acceso-escritorio.png) |
| Acceso móvil | [Antes](capturas/d6-1/antes-acceso-movil.png) | [Después](capturas/d6-1/despues-acceso-movil.png) |
| Panel escritorio | [Antes](capturas/d6-1/antes-panel-escritorio.png) | [Después](capturas/d6-1/despues-panel-escritorio.png) |
| Panel móvil | [Antes](capturas/d6-1/antes-panel-movil.png) | [Después](capturas/d6-1/despues-panel-movil.png) |
| Portal escritorio | [Antes](capturas/d6-1/antes-portal-escritorio.png) | [Después](capturas/d6-1/despues-funcionario-3-escritorio.png) |
| Portal móvil | [Antes](capturas/d6-1/antes-portal-movil.png) | [Después](capturas/d6-1/despues-funcionario-3-movil.png) |

| Solicitar rechazo en móvil | [Antes](capturas/d6-1/antes-rechazo-movil.png) | [Después](capturas/d6-1/despues-rechazo-movil.png) |
| Cola administrativa | [Antes](capturas/d5-4/revision-administrativa-escritorio.png) | [Después](capturas/d6-1/despues-resolucion-escritorio.png) |

## Resultados y límites

- PHPUnit en PostgreSQL 17 desechable aprobó 131 pruebas y 1.819 aserciones. Pint, Oxlint, TypeScript y el build de React finalizaron correctamente.
- Chrome C1–C5, D5.3 y D5.4 aprobaron. D5.4 recorrió las ocho combinaciones del portal y sus restricciones.
- El ensayo del panel cubrió 24 vistas y 82 comprobaciones, incluidas las cinco resoluciones 1920 × 1080, 1440 × 900, 1366 × 768, 768 × 1024 y 390 × 844. Verificó desbordamiento, menú contraíble, navegación activa y el control de contraseña.
- La restauración D5.5 aprobó 130 comprobaciones de las ocho cuentas originales, 16 comprobaciones visuales de los tres funcionarios en las cinco resoluciones y 82 comprobaciones del portal. Verificó los rechazos 403 de Laravel, resolución y revocación, con la misma huella de inventario antes y después.
- La demostración persistente permaneció disponible. Las pruebas que escribieron datos usaron clústeres desechables.

Se mantuvo la tipografía local y el costo adicional fue de **$0 CLP**. Vite emitió un aviso de tamaño para el bloque JavaScript minificado. El build se completó.

## Archivos y ejecución

Se actualizaron frontend/src/App.tsx, App.css, index.css, auth/LoginPage.tsx, campaign/RegistrationPortal.tsx, campaign/rejectionRequests.tsx y reporting/ReportingPages.tsx. También se actualizaron README, el manual de usuario en Markdown y PDF y las capturas. El respaldo del frontend está en entrega-d6.1/respaldo-frontend y el ZIP original D6 se conserva.

Abre http://127.0.0.1:5175. Si la demostración está detenida, desde la raíz ejecuta .\scripts\demo\Start.ps1. El listado está en .\scripts\demo\Account.ps1 y la detención en .\scripts\demo\Stop.ps1. Consulta la [guía de demostración](demostracion-local-d5.md).

Paquete actualizado en entrega-d6.1/Navidad-Solidaria-Municipal-D6.1.zip, junto con el inventario y su SHA-256.
