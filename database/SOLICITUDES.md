# Solicitudes, reservas y avisos

## Publicación en pruebas

1. Respaldar la base de pruebas. Aplicar `migrations/002_solicitudes_notificaciones.sql` antes de subir el código. Es aditiva e idempotente; no migra ni modifica los préstamos existentes.
2. Subir los PHP modificados y los nuevos directorios `includes`, `bin` y `assets/solicitudes.css`. Conservar la configuración privada de conexión del servidor. No subir tests ni credenciales al directorio público.
3. Configurar las variables abajo en el archivo privado que ya carga `conexion.php`. Un archivo `.env` no es cargado automáticamente por PHP.
4. Programar `php /ruta/privada/al/proyecto/bin/procesar_avisos.php` cada minuto en Hostinger. Usar la ruta absoluta y el PHP de la cuenta. El proceso exige CLI; no exponer un endpoint cron público.
5. Validar primero aprobación, rechazo, entrega, vencimiento y devolución. Después habilitar correo y comprobar recepción real en el buzón de pruebas.

## Configuración

```text
LOAN_MAX_COPIES=3
APP_URL=https://pruebas.bibliocmd.com
MAIL_ENABLED=0
MAIL_FROM=biblioteca@bibliocmd.com
MAIL_TEST_RECIPIENT=BUZON_REAL_CONTROLADO_POR_EL_RESPONSABLE
MAIL_REQUEST_RECIPIENTS=CORREO_REGISTRADO_DEL_RESPONSABLE
```

`MAIL_FROM` es un ejemplo, no un buzón creado. El transporte usa `mail()` de PHP: requiere que el hosting tenga envío de correo configurado y permita el remitente elegido. Si el proveedor exige SMTP autenticado, configurar un relay del servidor o sustituir el transporte por un proveedor/cliente SMTP antes de habilitarlo. Configurar SPF/DKIM según el proveedor. No se han configurado cuentas externas ni se ha verificado entrega real.

En development/testing, si no existe `MAIL_TEST_RECIPIENT_MAP`, los avisos de circulación van a `MAIL_TEST_RECIPIENT`. Con el mapa configurado se usa el destino autorizado para cada cuenta y los avisos de las demás quedan únicamente en la campana. En production se usa el correo registrado de cada usuario y se ignora el mapa de pruebas. Los enlaces de verificación y recuperación de acceso siempre van al titular, sin redirección al buzón de pruebas. Dejar `MAIL_ENABLED=0` conserva los avisos de circulación pendientes sin enviarlos. Cambiar APP_ENV y APP_URL explícitamente al publicar; no copiar configuración de producción a pruebas.

### Distribución individual en pruebas

`MAIL_TEST_RECIPIENT_MAP` es un objeto JSON en la configuración privada: las claves son los correos registrados de las cuentas y los valores son los buzones autorizados para sus avisos. Ejemplo ficticio:

```text
MAIL_TEST_RECIPIENT_MAP={"administrador@example.invalid":"buzon-responsable@example.invalid","alumno@example.invalid":"buzon-alumno@example.invalid"}
```

No modifica usuarios, contraseñas, roles ni permisos. Las cuentas no listadas conservan la notificación con `correo_estado=omitido`, sin marcarla leída ni consumir intentos. Un objeto vacío omite todos los envíos de circulación de pruebas; no vuelve a la redirección masiva. Una configuración inválida detiene los envíos antes de llamar al transporte. Los mensajes aceptados anteriormente no se reenvían.

La publicación requiere primero `migrations/004_destinatarios_correo.sql`, después `includes/correo_destinos.php`, `includes/correo_cola.php`, `correos.php` y `bin/procesar_avisos.php`, y por último activar el mapa privado. Los datos reales de destinatarios se mantienen fuera de Git.

Una persona que use dos cuentas (administrador y solicitante) puede recibir dos avisos por una solicitud: el de revisión y su confirmación personal. Esos eventos distintos se conservan.

### Correos de nuevas solicitudes

Aplicar `migrations/004_destinatarios_correo.sql` antes de activar esta selección. `MAIL_REQUEST_RECIPIENTS` contiene uno o varios correos registrados de administradores o bibliotecarios activos, separados por comas; no crea cuentas ni concede permisos. Confirmar las cuentas con el responsable antes de configurarlo. Una lista vacía deja los avisos a gestores únicamente en la campana. Si la variable no existe, se conserva el envío anterior a todos los gestores para permitir una publicación gradual.

El filtro afecta solo al evento `nueva`. Las confirmaciones y los cambios de estado dirigidos al solicitante se conservan. En pruebas los mensajes siguen la distribución del mapa si existe, o se redirigen a `MAIL_TEST_RECIPIENT` si no existe: con un responsable hay dos correos al crear una solicitud (responsable y solicitante), más los cambios posteriores.

Los avisos descartados para correo se guardan con estado `omitido`, visible como «Solo campana», sin marcarlos como leídos ni consumir intentos. La selección se evalúa al procesar los pendientes y reintentos. Cambiarla no reenvía mensajes ya aceptados ni vuelve a poner en cola los omitidos. Una configuración con direcciones inválidas detiene el proceso de correo antes de enviar; no afecta la creación de solicitudes.

Para revertir la selección, retirar `MAIL_REQUEST_RECIPIENTS` de la configuración privada. Conservar el valor `omitido` del esquema y el historial; no convertir avisos históricos en pendientes.

## Reglas

- Alumno y profesor solicitan; administrador y bibliotecario revisan.
- Pendiente no descuenta stock. Aprobar reserva durante 24 horas y descuenta stock dentro de la misma transacción que guarda los avisos.
- Máximo configurable de 3 ejemplares por usuario entre reservas aprobadas y préstamos activos. Se verifica al solicitar, aprobar y registrar un préstamo manual.
- Rechazar requiere motivo. Entregar crea un préstamo y no vuelve a descontar stock. El plazo solicitado (1–30 días) comienza con la entrega.
- Vencer libera el stock una sola vez. El cron procesa hasta 200 reservas por ejecución; las páginas de solicitudes también procesan vencimientos. La liberación depende del cron y puede retrasarse hasta su siguiente ejecución.
- Las fechas nuevas se guardan en UTC y se muestran en hora de Bogotá. Las fechas históricas de préstamos se conservan.
- Los avisos son privados del destinatario. El contador se consulta cada 30 segundos. Las acciones nuevas requieren POST y CSRF.
- Cola: 50 correos por ejecución, hasta 5 intentos con 10 minutos entre intentos. `correos.php` permite a gestores ver el estado y reencolar fallidos.
- «Aceptado» significa aceptado por el transporte, no entrega confirmada ni lectura. No hay webhooks de entrega. El envío no es exactamente una vez: un cierre después de enviar y antes de guardar puede provocar duplicado al reintentar; el Message-ID es estable.
- Las cuentas inactivas no reciben correo. No se incluyen contraseñas en avisos. WhatsApp no está incluido.

## Pruebas locales

`tests/solicitudes_integracion.php` exige una instancia MariaDB desechable exclusivamente en 127.0.0.1:33318 con root sin contraseña. Crea y elimina una base aleatoria `qa_solicitudes_*`; no lee conexion.php. Usa transportes simulados y nunca envía correo real. Ejecutar con PHP 8.2 y pdo_mysql/mbstring.

`tests/correo_destinatarios.php` usa esa misma instancia aislada y una base nueva `qa_correo_*`. Comprueba la selección de responsables, avisos de campana conservados, reintentos, cambios de estado del solicitante, lista vacía, pérdida del rol de gestor y compatibilidad con la configuración anterior. También verifica distribución individual, omisión de cuentas ficticias, conservación de accesos, mapa inválido y aislamiento respecto de producción. Los envíos son simulados y la base se elimina al terminar. El 29 de octubre de 2026 pasaron sus 44 comprobaciones y las 26 de integración de solicitudes.

## Publicación de correo individual, 29 de octubre de 2026

- Publicado únicamente en `public_html/pruebas`: los cuatro PHP de distribución y seguimiento; aplicada la migración 004 a la base de pruebas.
- Valentina Suarez (id 17) y Karla Martinez (id 18) se comprobaron como administradoras activas. Sus destinos de notificación se configuraron con los buzones indicados por el propietario. No se editaron sus cuentas ni sus roles.
- Se conserva el buzón de pruebas existente para las dos cuentas de Andrés: administrador (id 16) y alumno (id 2). Los otros gestores de pruebas conservan únicamente la campana. `MAIL_REQUEST_RECIPIENTS` no se activó; la selección se realiza mediante `MAIL_TEST_RECIPIENT_MAP`.
- Respaldo previo: `/respaldo-correo-pruebas-20261029.zip`, fuera de `public_html`. Contiene la configuración anterior y los tres PHP reemplazados, con nombres simples: restaurar `config-anterior.php` como `.biblio-env.php`, `procesar_avisos.php` en `bin/`, `correo_cola.php` en `includes/` y `correos.php` en la raíz de pruebas. El nuevo `includes/correo_destinos.php` puede quedar sin uso al restaurar.
- Antes de publicar había 74 notificaciones aceptadas y ninguna pendiente o fallida. La ampliación del enum conservó esos 74 registros. No se crearon solicitudes ni se reencolaron correos históricos para probar.
- Se comprobó igualdad de la configuración privada guardada con la preparada y la salida del cron por minuto: `Correos aceptados por el transporte: 0`. Captura: `infra/hostinger/correo-individual-cron-20261029.jpg`. La recepción real en los buzones nuevos queda por comprobar con la siguiente solicitud.
- Producción no se modificó. La publicación fue manual y selectiva; los cambios aún no están sincronizados con la rama de despliegue automático.

Para volver al código anterior, primero entregar o vencer todas las reservas aprobadas: el código antiguo no conoce esas reservas. No borrar tablas con reservas activas.

`tests/solicitudes_http.php` usa la instancia aislada en 33318 y un servidor PHP temporal en 127.0.0.1:8098. Comprueba login, CSRF, privacidad, roles, escape HTML, aprobación, entrega y el límite del préstamo manual. Exige cURL y rechaza ejecutarse si existe `.biblio-env.php`, para no usar configuración externa. Cierra el servidor y elimina su base aleatoria al terminar.

## Publicación verificada el 12 de octubre de 2026

- Publicado manualmente solo en `public_html/pruebas`; migración aplicada a `u620055691_biblio_test`.
- Respaldo de archivos en `respaldo-pruebas-20261012-solicitudes/pruebas`, fuera de public_html. Respaldo SQL descargado en el equipo del responsable antes de migrar.
- Configuración privada de pruebas: correo habilitado, remitente `biblioteca@bibliocmd.com`, destinatario exclusivo de pruebas configurado por el responsable. No se creó un buzón ni se configuró SMTP; se usa mail() del hosting.
- Cron cada minuto: `/usr/bin/php /home/u620055691/domains/bibliocmd.com/public_html/pruebas/bin/procesar_avisos.php`. Su salida confirmó ejecución correcta.
- Verificación remota con solicitud temporal: aprobación desde el portal, stock 9 a 8, vencimiento simulado y restitución a 9. Ambos correos aceptados en el primer intento; el responsable confirmó recepción del correo de aprobación. Datos temporales retirados.
- Se corrigió un enlace duplicado al seguimiento de correos. Producción no se modificó.
- El despliegue automático de pruebas continúa ligado a GitHub. Incorporar estos archivos a la rama antes de un nuevo despliegue automático para conservar la publicación manual.

## Acceso público, 12 de octubre de 2026

- Migración aditiva `003_acceso_publico.sql` aplicada en pruebas: tablas de tokens y límites persistentes. No modifica usuarios existentes.
- Publicados login.php, registro.php, recuperar.php, confirmar.php, includes/acceso.php, includes/acceso_publico.php y assets/acceso.css.
- Registro por dominio exacto: estudiante.cmd.edu.co (alumno), profesor.cmd.edu.co (profesor). Nunca concede administrador ni bibliotecario.
- El registro pide nombre y correo. La cuenta y su contraseña se crean únicamente al consumir el enlace de verificación. Tokens aleatorios almacenados como SHA-256, duración 30 minutos, un solo uso. Recuperación exige cuenta activa y conserva el rol.
- Envío inmediato mediante mail(), con MAIL_ENABLED, MAIL_FROM y APP_URL ya configurados. Los enlaces de identidad NO usan MAIL_TEST_RECIPIENT. Un fallo de transporte invalida el enlace y se registra sin datos secretos. La respuesta pública es neutral para no revelar cuentas existentes. No requiere otra tarea cron.
- Contraseñas nuevas de al menos 12 caracteres y máximo 72 bytes con bcrypt; se mantienen cuentas anteriores y se actualiza su hash al iniciar sesión cuando es compatible. Recuperar la contraseña no revoca sesiones ya iniciadas.
- Validación local: 35 comprobaciones de integración de acceso, 15 HTTP de acceso y 21 HTTP de solicitudes aprobadas; fixtures aisladas y sin enviar correos externos. Validación remota: pantallas públicas y rechazo de dominio externo correctos. Entrega de enlace a buzón institucional pendiente de comprobación por su titular.
- El control del navegador no aplicó el tamaño móvil solicitado (permaneció en 820 px). CSS incluye breakpoint a 760 px; la revisión visual móvil remota queda pendiente.
