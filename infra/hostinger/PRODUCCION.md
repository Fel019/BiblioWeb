# Estado del despliegue de producción

## Publicación de la versión de pruebas: 2026-11-30 (America/Bogota)

- Publicada la versión descargada de `public_html/pruebas`, con sus cambios manuales vigentes: solicitudes, reservas y entrega, campana y correos, acceso y recuperación, catálogo y año de publicación, filtros y reportes.
- No se copiaron registros de pruebas. Antes y después de las migraciones, producción conserva 3 usuarios, 0 libros y 0 préstamos. Se aplicaron 002, 003 y 004 a `u620055691_biblio_prod`; hay 7 tablas.
- Respaldo completo de archivos: `/respaldo-produccion-20261130/public_html/`. En la misma carpeta están `produccion-antes.sql`, `config-produccion-antes.php` y el paquete de publicación. Todo queda fuera del directorio público.
- Se conserva `/.biblio-prod.php` fuera de `public_html`. `conexion.php` admite esa ubicación cuando no existe `.biblio-env.php`; se conservan las credenciales y se configura APP_ENV=production, APP_URL=https://bibliocmd.com, MAIL_ENABLED=1, MAIL_FROM=biblioteca@bibliocmd.com y límite de 3 ejemplares. El mapa de destinatarios de pruebas no se copia a producción.
- Cron nuevo cada minuto: `/usr/bin/php /home/u620055691/domains/bibliocmd.com/public_html/bin/procesar_avisos.php`. Su salida verificada fue `Correos aceptados por el transporte: 0`. El cron de pruebas se conserva por separado.
- Validación: 36 PHP sin errores de sintaxis; 151 comprobaciones locales (26 circulación, 34 HTTP de solicitudes, 44 correo, 32 acceso y 15 HTTP de acceso), con base desechable y sin correos externos. Los 48 archivos del paquete se compararon por SHA-256 contra una descarga posterior de producción: todos idénticos.
- Verificado el acceso público renovado de producción y la ejecución real del cron. La recepción de mensajes y el recorrido con cuentas reales no se afirmaron como probados.
- La configuración Git de Hostinger sigue vinculada a `codex/revision-valentina-staging` y `public_html/pruebas`. Esta publicación de producción es selectiva y manual; el código se conserva en la rama de publicación y main. No pulsar Redistribuir sobre la antigua rama de pruebas sin incorporar primero sus cambios manuales.
- Reversión: restaurar únicamente los archivos de producción desde el respaldo y la configuración privada anterior, sin reemplazar la subcarpeta `pruebas`. Conservar tablas y registros nuevos; antes de volver al código anterior, resolver las reservas aprobadas. No restaurar un SQL antiguo sobre actividad nueva.

## Corrección del nombre: 2026-10-22 (America/Bogota)

- Nombre confirmado por el propietario: Institución Educativa Llano Verde Sede Calimio Desepaz.
- PR: https://github.com/Fel019/BiblioWeb/pull/4, fusionado por Fel019. Commit de main: 45092f7d3002a2ceb68084841c56b34ab36d79b4.
- Producción: corregidas 12 referencias en nueve PHP (index, libros, libros_disponibles, login, prestamos, prestamos_usuario, realizar_prestamo, reportes y usuarios).
- Pruebas: corregidas 14 referencias en ocho PHP raíz y las plantillas compartidas includes/acceso_publico.php e includes/solicitudes_web.php. Las dos plantillas se editaron sobre el contenido vigente del servidor para sustituir únicamente el nombre.
- Respaldos previos, fuera de public_html: /respaldo-desepaz-produccion-20261022/ y /respaldo-desepaz-pruebas-20261022/.
- Las imágenes, la base de datos, la configuración y los permisos permanecieron intactos. No se volvió a ejecutar el despliegue automático de pruebas; su código local conserva los cambios pendientes anteriores.
- Verificación: PHP sin errores de sintaxis en los archivos modificados, búsqueda sin la grafía anterior en el código activo local y revisión visual de ambos accesos públicos. Las pantallas autenticadas no se recorrieron durante esta corrección de texto.
- Capturas actuales: desepaz-pruebas-20261022.jpg y desepaz-produccion-20261022.jpg. Las referencias y capturas anteriores se conservan como registro histórico.

## Actualización de identidad: 2026-10-19 (America/Bogota)

- PR de identidad: https://github.com/Fel019/BiblioWeb/pull/3, fusionado por Fel019.
- Commit de main: e58188de959df142d2e2b867724d5ae19424fcb2. Cambio de identidad: b11fc1071b11acfbad8cb4195b22b1fe8f4d2b00.
- Publicados manualmente en public_html: estilos.css, index.php, libros.php, libros_disponibles.php, login.php, prestamos.php, prestamos_usuario.php, realizar_prestamo.php, reportes.php y usuarios.php.
- Añadidos en public_html/assets: Llanoverde.png y Llanoverde-transparente.png.
- Respaldo verificado de los diez archivos reemplazados: /respaldo-identidad-produccion-20261019/, fuera de public_html.
- Se conservaron conexion.php, .htaccess, la configuración privada y la base de datos. La integración Git de Hostinger continúa apuntando a public_html/pruebas.
- Verificado en https://bibliocmd.com/login.php: nombre de Llano Verde Sede Calimio Decepaz, escudo transparente cargado y escudo de fondo. El CSS usa ?v=identidad20261019. Captura: identidad-produccion-20261019.jpg.
- Validación previa del cambio: 21 archivos PHP raíz sin errores de sintaxis y git diff --check correcto. No se repitieron pruebas autenticadas de los módulos durante esta publicación de identidad.
- Protección de main, ajustada a solicitud del propietario: enforce_admins=false. Fel019 es el único administrador y sigue siendo el único CODEOWNER. Para colaboradores se conservan una aprobación requerida, revisión de CODEOWNER, invalidación de aprobaciones anteriores y aprobación del último push por otra persona. Force push y eliminación siguen deshabilitados.
- La excepción permite a Fel019 fusionar sus propios PR como administrador; no crea una revisión de autoaprobación. La solicitud de revisión a Karla del PR #3 fue retirada.

## Despliegue inicial

Fecha: 2026-09-20.

- Versión base: main, commit 86d221c4670e9e83efd6323e49d13b5b04778d01.
- Destino: bibliocmd.com, directorio public_html.
- Método: paquete ZIP extraído sin sobrescribir archivos existentes. No se cambió el despliegue Git de pruebas.
- Excluye los cambios visuales pendientes de Valentina. No se fusionó ningún PR ni se modificaron protecciones de main.
- Adaptaciones exclusivas del servidor: conexion.php lee ../.biblio-prod.php, informa errores genéricos; .htaccess define index.php, desactiva listados y bloquea test.php y archivos de metadatos.
- Configuración privada: .biblio-prod.php está fuera de public_html; DB_HOST localhost, DB_NAME u620055691_biblio_prod, DB_USER u620055691_app_prod. El propietario guardó la contraseña; la conexión fue verificada desde el login público.
- Base de producción: tablas usuarios, libros y prestamos creadas, sin registros.
- Pruebas: public_html/pruebas y base u620055691_biblio_test permanecen separados. Se comprobó su pantalla de login después de instalar producción.
- Validación del paquete: los 21 archivos PHP de raíz pasan php -l. Producción muestra el login de Colegio Parroquial Nuestra Señora de los Andes y la conexión PDO se establece correctamente. Falta validar inicio de sesión y módulos con la cuenta administradora inicial.

## Pendiente para completar

1. Conexión MySQL completada y verificada.
2. Definir y preparar la cuenta administradora inicial con el propietario.
3. Verificar conexión, login, módulos y exportación en producción.

Un despliegue futuro desde Git puede reemplazar conexion.php. Debe conservarse o integrarse explícitamente la adaptación de configuración, y nunca agregarse el archivo privado de credenciales al repositorio o al paquete público.
