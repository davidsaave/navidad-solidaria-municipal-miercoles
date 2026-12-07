# Preparación de GitHub y actualización local de la demostración

## Historial y publicación futura

La inspección local registró cero commits y ningún remoto. Antes de iniciar el historial, el equipo debe confirmar quiénes son autores y qué contribuciones verificables existen fuera de este directorio. Si no hay historial previo recuperable, registrar el estado actual mediante un primer commit honesto con la fecha y autor reales, después de revisar el conjunto de archivos que se incorporará.

1. Revisar la lista de código del ZIP local y las exclusiones del repositorio. Mantener fuera credenciales, entornos locales, respaldos, archivos privados, dependencias instaladas y artefactos de prueba con datos.
2. Revisar en equipo el diff inicial y asociar las contribuciones futuras a commits y revisiones reales. Conservar las fuentes originales que acrediten autoría cuando existan.
3. Tras autorización, crear el repositorio privado usando el nivel gratuito disponible y vincular el remoto. Publicar el historial real y conceder al docente el acceso acordado.
4. Verificar acceso con una cuenta autorizada, revisar el árbol publicado y agregar el enlace comprobado a la entrega.

## Actualización futura de la demostración persistente

1. Acordar la versión, ventana y responsables. Confirmar la compatibilidad del código y el esquema actual con el candidato. Dejar la instancia persistente activa durante el ensayo inicial.
2. Registrar versiones, identidad del servidor, huellas de archivos y cantidades de control. Preparar respaldo de esquema y datos y una copia separada de los archivos privados. Conservar las claves y credenciales existentes mediante el mecanismo protegido del entorno.
3. Restaurar los respaldos en un clúster desechable bajo autorización específica. Validar allí carga y arranque, tres perfiles, inscripciones, asignación, entrega, rendición de 15 hojas y conciliación. Cualquier cambio de esquema requiere autorización expresa y verificación dedicada.
4. Preparar directorios de versión separados y un punto de retorno a la versión anterior. Durante una ventana autorizada, detener las escrituras, verificar el último respaldo y cambiar al candidato con la configuración persistente protegida.
5. Ejecutar pruebas de salud y conciliación antes de reabrir la operación. Ante diferencias, errores de arranque o pérdida de acceso, detener el candidato y volver a la versión y respaldo previamente verificados. Registrar cada decisión.

## Defensa

Presentar el problema municipal, recorrer inscripción, validación, reserva y entrega con los tres perfiles, verificar persistencia y mostrar la rendición. Distribuir entre los integrantes la explicación de Laravel y permisos, React, PostgreSQL, evidencia de prueba y límites observados. Acordar los roles y practicar la recuperación en el entorno desechable.


## Verificación previa del primer commit

El checkout activo ya contiene un directorio Git y la rama todavía carece de commits. Separar el estado académico de los archivos del sistema. La comprobación con `git check-ignore` identificó `backend/.env` como ignorado y dejó `usuarios.txt` fuera de las exclusiones actuales. Antes de preparar el índice Git, añadir exclusiones bajo aprobación e incluir únicamente rutas revisadas del código y configuraciones de ejemplo. Revisar el contenido del índice con `git diff --cached` y la lista de archivos con `git diff --cached --name-only`. El primer commit y la publicación requieren autorización.

El costo adicional autorizado es $0 CLP. Para la publicación futura, verificar las condiciones vigentes del plan gratuito de GitHub, el acceso docente a un repositorio privado y los límites aplicables antes de crear recursos. Mantener desactivadas las funciones con costo y evitar adjuntar datos operativos al repositorio.

## Auditoría de dependencias

Cuando se habilite conectividad para la revisión y se autoricen consultas a los registros, ejecutar `composer audit --locked --no-interaction` desde backend y `npm audit --json` desde frontend. Registrar la fecha, versiones y resultado de cada comando. Estos comandos consultan servicios externos. La conectividad y el resultado de ambas auditorías quedan pendientes en esta revisión local.

Para E3.8.1 se seleccionó Documents como origen del código. Usar las rutas incluidas en el ZIP técnico como base de revisión del índice Git y cotejarlas con el manifiesto de comparación. Excluir `usuarios.txt`, `.env` reales, cachés, dependencias locales, paquetes académicos, respaldos y almacenamiento privado. Las plantillas `.env.example` se revisan de forma separada antes de incorporarlas. Revisar también que los scripts de prueba generen datos y credenciales de demostración durante su ejecución.
