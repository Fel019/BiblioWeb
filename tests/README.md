# Regresión funcional del portal

`regresion_portal.php` usa únicamente MariaDB en `127.0.0.1:33317`, base `biblioweb_regression`, y la aplicación en `http://127.0.0.1:8087`. No reutiliza la conexión del portal remoto.

Crear una instancia temporal nueva con `mysql_install_db.exe` de XAMPP, en un directorio temporal vacío, y ejecutarla con `mysqld.exe --no-defaults`, ese datadir, puerto 33317 y `--bind-address=127.0.0.1`. No apuntar al datadir habitual de XAMPP. No instalar servicios.

Ejecutar `php -d extension=zip tests/regresion_portal.php --seed` una sola vez en esa base vacía.

Arrancar el servidor PHP local con estas variables de entorno para ese proceso:

```text
APP_ENV=development
DB_HOST=127.0.0.1;port=33317
DB_NAME=biblioweb_regression
DB_USER=root
DB_PASSWORD=
```

Comando PHP: `php -d extension=zip -d session.save_path=RUTA_TEMPORAL_ESCRIBIBLE -S 127.0.0.1:8087 -t RUTA_DEL_REPOSITORIO`.

Ejecutar `php -d extension=zip tests/regresion_portal.php`. Resultado esperado en fixtures nuevas: **75 comprobaciones correctas**. El script crea préstamos y devuelve sus ejemplares en la base temporal; una nueva ejecución completa requiere fixtures nuevas. Finalizar los dos procesos locales después de probar. Nunca publicar las fixtures ni el servidor de prueba.
