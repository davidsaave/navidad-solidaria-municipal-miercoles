# Corrección de Laravel en E3.8.3

El aviso oficial identifica a Laravel 13.43.0 como afectado por CVE-2026-142610 y a 13.44.1 como versión corregida. El impacto descrito corresponde al consumo de recursos durante la validación numérica. Referencia: https://github.com/advisories/GHSA-c25c-x5r7-2v5m

Se respaldaron composer.json y composer.lock. La actualización se resolvió en la extracción del código con Composer limitado a laravel/framework 13.44.1. La comparación de los paquetes de desarrollo y producción confirmó un cambio de versión, 13.43.0 a 13.44.1 en laravel/framework. Sanctum 4.4.0 y Spatie Permission 8.0.0 se mantuvieron. Composer comprobó la plataforma PHP y reportó cero avisos. npm audit reportó cero avisos sobre el lockfile del frontend.

Se conservaron los archivos de entorno, las migraciones existentes y el código de aplicación. Las pruebas de seguridad y concurrencia se ejecutan únicamente en el perfil PostgreSQL verificado del laboratorio. La versión de la demostración persistente se mantiene fuera del alcance de esta revisión.
