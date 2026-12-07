# Recuperación del entorno desechable E3.8.2

La revisión inicial encontró PostgreSQL 17.12 y los ejecutables de administración, restauración, consulta e inicialización. El puerto 55432 estaba sin respuesta. El puerto 5432 respondía y se reservó fuera de las pruebas. Se revisaron los candidatos históricos mediante sus directorios, archivos de configuración y estado, sin una identificación inequívoca que justificara reactivarlos. Se conservaron sus clústeres y respaldos.

Se inicializó un clúster PostgreSQL nuevo en Documents con autenticación SCRAM, escucha en 127.0.0.1 y credenciales y claves de aplicación independientes. Las claves anteriores quedan asociadas a sus entornos originales. Los datos nuevos se generaron con la configuración aislada, por lo que el ensayo no depende de descifrar información de un respaldo anterior.

Antes de cada corrida se cotejaron la identidad de control en disco, el identificador obtenido mediante SQL, el puerto, la base y el usuario efectivo de Laravel. Se usó 55432 para la revisión SQL y los flujos de navegador y 56549 para el perfil de concurrencia desechable previsto por las pruebas del repositorio. Cada arranque se limitó al directorio nuevo y se detuvo al acabar ese bloque.

Se ejecutó el DDL y DML sintético del paquete en una base separada. La prueba de catálogo verificó 48 tablas, 88 claves foráneas, 63 restricciones CHECK y una inscripción vinculada. Las comprobaciones negativas acreditaron SQLSTATE 23503 y 23514.

La primera corrida de PHPUnit identificó extensiones GD, Sodium y Zip de PHP disponibles en disco y ausentes de la configuración efectiva, además de un perfil de base distinto del esperado por la prueba de concurrencia. Las extensiones se habilitaron mediante un INI adicional del proceso local. La configuración global y los archivos .env originales se conservaron.
