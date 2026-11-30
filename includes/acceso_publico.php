<?php
require __DIR__.'/../conexion.php';
require __DIR__.'/acceso.php';
if (session_status()!==PHP_SESSION_ACTIVE) {
    session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off','samesite'=>'Lax']);
    session_start();
}
header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer'); header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; style-src 'self'; img-src 'self'; script-src 'none'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
$_SESSION['acceso_csrf']=$_SESSION['acceso_csrf']??bin2hex(random_bytes(32));
$flujo=$flujo??'login'; $error=''; $mensaje=''; $correo=''; $nombre=''; $tokenInfo=null;
if ($flujo==='confirmar' && isset($_GET['token'])) {
    $_SESSION['acceso_token']=is_string($_GET['token']) && preg_match('/^[a-f0-9]{64}$/D',$_GET['token'])?$_GET['token']:'';
    header('Location: confirmar.php'); exit;
}
try {
    if ($flujo==='confirmar') $tokenInfo=accesoToken($conn,(string)($_SESSION['acceso_token']??''));
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        if (!is_string($_POST['csrf']??null) || !hash_equals($_SESSION['acceso_csrf'],$_POST['csrf'])) { http_response_code(403); throw new DomainException('El formulario venció. Recarga la página e inténtalo de nuevo.'); }
        $ip=(string)($_SERVER['REMOTE_ADDR']??'local');
        if (!accesoLimite($conn,'ip:'.$flujo.':'.$ip, $flujo==='login'?30:10,900)) { http_response_code(429); throw new DomainException('Has realizado varios intentos. Espera 15 minutos antes de volver a intentarlo.'); }
        if ($flujo==='confirmar') {
            if (!$tokenInfo) throw new DomainException('El enlace venció o ya fue utilizado. Solicita uno nuevo.');
            $password=is_string($_POST['password']??null)?$_POST['password']:'';
            if ($password!==($_POST['confirmacion']??'')) throw new DomainException('Las contraseñas no coinciden.');
            $resultado=accesoCompletar($conn,(string)$_SESSION['acceso_token'],$password);
            unset($_SESSION['acceso_token']); $_SESSION['acceso_mensaje']=$resultado==='registro'?'Tu correo está verificado y tu cuenta está lista. Ya puedes iniciar sesión.':'Tu contraseña fue actualizada. Inicia sesión con la nueva contraseña.';
            header('Location: login.php'); exit;
        }
        $correo=accesoCorreo(is_string($_POST['correo']??null)?$_POST['correo']:'');
        if ($flujo==='login') {
            if (!accesoLimite($conn,'login:'.$correo,10,900)) throw new DomainException('No fue posible iniciar sesión. Revisa los datos o espera unos minutos.');
            $password=is_string($_POST['password']??null)?$_POST['password']:'';
            if (strlen($password)>1024) throw new DomainException('No fue posible iniciar sesión.');
            $usuario=accesoAutenticar($conn,$correo,$password);
            if (!$usuario) throw new DomainException('Correo o contraseña incorrectos, o cuenta inactiva.');
            session_regenerate_id(true);
            $_SESSION['id']=$usuario['id']; $_SESSION['usuario']=$usuario['nombre']; $_SESSION['rol']=$usuario['rol'];
            unset($_SESSION['acceso_token']); $_SESSION['acceso_csrf']=bin2hex(random_bytes(32));
            header('Location: '.(in_array($usuario['rol'],['administrador','bibliotecario'],true)?'usuarios.php':'index.php')); exit;
        }
        $nombre=trim(is_string($_POST['nombre']??null)?$_POST['nombre']:'');
        if ($flujo==='registro') { accesoRol($correo); if (mb_strlen($nombre)<2 || mb_strlen($nombre)>150) throw new DomainException('Escribe tu nombre completo.'); }
        $mensaje=$flujo==='registro'?'Si el correo puede registrarse, recibirás un enlace para verificarlo y crear tu contraseña. Si ya tienes cuenta, inicia sesión o recupera tu contraseña.':'Si el correo corresponde a una cuenta activa, recibirás un enlace para crear una nueva contraseña.';
        if (accesoLimite($conn,'correo:'.$flujo.':'.$correo,3,900)) {
            $nuevoToken=accesoEmitir($conn,$flujo,$correo,$nombre);
            if ($nuevoToken) {
                try { if (!accesoEnviar($conn,$flujo,$correo,$nuevoToken)) throw new RuntimeException('Transporte rechazado'); }
                catch(Throwable $e) {
                    $conn->prepare('UPDATE acceso_tokens SET usada=UTC_TIMESTAMP() WHERE token_hash=?')->execute([hash('sha256',$nuevoToken)]);
                    error_log('BiblioWeb: no fue posible enviar un enlace de acceso.');
                }
            }
        }
        $_SESSION['acceso_aviso']=$mensaje; header('Location: '.($flujo==='registro'?'registro.php':'recuperar.php')); exit;
    }
} catch (DomainException $e) { $error=$e->getMessage(); }
catch(Throwable $e) { error_log('BiblioWeb: error interno de acceso ('.$e->getCode().').'); $error='No fue posible completar la operación. Inténtalo de nuevo más tarde.'; http_response_code(503); }
if (isset($_SESSION['acceso_aviso'])) { $mensaje=$_SESSION['acceso_aviso']; unset($_SESSION['acceso_aviso']); }
if ($flujo==='login' && isset($_SESSION['acceso_mensaje'])) { $mensaje=$_SESSION['acceso_mensaje']; unset($_SESSION['acceso_mensaje']); }
$titulos=['login'=>'Bienvenido de nuevo','registro'=>'Crea tu cuenta','recuperacion'=>'Recupera tu contraseña','confirmar'=>'Crea tu contraseña'];
$subtitulos=['login'=>'Ingresa para descubrir libros y gestionar tus solicitudes.','registro'=>'Usa el correo institucional que te asignó el colegio.','recuperacion'=>'Te enviaremos un enlace temporal a tu correo registrado.','confirmar'=>'Elige una contraseña segura para proteger tu cuenta.'];
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= accesoEscape($titulos[$flujo]) ?> | BiblioWeb</title><link rel="stylesheet" href="assets/acceso.css?v=20261012c"></head><body>
<main class="acceso-shell"><section class="acceso-brand"><a href="login.php" class="brand"><img src="assets/Llanoverde-transparente.png" alt="Escudo de la institución"><span>Biblioteca escolar<br><strong>Llano Verde · Calimio Desepaz</strong></span></a><div><span class="eyebrow">UN ESPACIO PARA APRENDER</span><h1>Tu próxima historia<br>comienza aquí.</h1><p>Explora el catálogo, solicita tus libros y sigue tus préstamos desde un solo lugar.</p><div class="brand-line"></div><small>Institución Educativa Llano Verde<br>Sede Calimio Desepaz</small></div><span class="brand-footer">Leer nos conecta.</span></section>
<section class="acceso-card"><nav aria-label="Acceso"><a href="login.php" <?= $flujo==='login'?'aria-current="page"':'' ?>>Iniciar sesión</a><a href="registro.php" <?= $flujo==='registro'?'aria-current="page"':'' ?>>Crear cuenta</a></nav><div class="acceso-form"><h2><?= accesoEscape($titulos[$flujo]) ?></h2><p class="subtitle"><?= accesoEscape($subtitulos[$flujo]) ?></p>
<?php if ($mensaje): ?><div class="notice success" role="status"><?= accesoEscape($mensaje) ?></div><?php endif; ?>
<?php if ($error): ?><div class="notice error" role="alert"><?= accesoEscape($error) ?></div><?php endif; ?>
<?php if ($flujo==='confirmar' && !$tokenInfo): ?><div class="notice">Este enlace venció, ya fue utilizado o no es válido.</div><a class="button" href="recuperar.php">Recuperar contraseña</a><a class="back" href="registro.php">Solicitar otro enlace de registro</a>
<?php else: ?>
<form method="post"><input type="hidden" name="csrf" value="<?= accesoEscape($_SESSION['acceso_csrf']) ?>">
<?php if ($flujo==='registro'): ?><label for="nombre">Nombre completo</label><input id="nombre" name="nombre" autocomplete="name" maxlength="150" value="<?= accesoEscape($nombre) ?>" required><?php endif; ?>
<?php if ($flujo!=='confirmar'): ?><label for="correo"><?= $flujo==='registro'?'Correo institucional':'Correo electrónico' ?></label><input type="email" id="correo" name="correo" autocomplete="username" maxlength="150" value="<?= accesoEscape($correo) ?>" required><?php endif; ?>
<?php if ($flujo==='login' || $flujo==='confirmar'): ?><label for="password"><?= $flujo==='confirmar'?'Nueva contraseña':'Contraseña' ?></label><input type="password" id="password" name="password" autocomplete="<?= $flujo==='login'?'current-password':'new-password' ?>" <?= $flujo==='confirmar'?'minlength="12" maxlength="72"':'' ?> required><?php endif; ?>
<?php if ($flujo==='confirmar'): ?><p class="hint">Usa al menos 12 caracteres. Puedes elegir una frase que recuerdes.</p><label for="confirmacion">Confirma tu contraseña</label><input type="password" id="confirmacion" name="confirmacion" autocomplete="new-password" minlength="12" maxlength="72" required><?php endif; ?>
<?php if ($flujo==='login'): ?><a class="forgot" href="recuperar.php">¿Olvidaste tu contraseña?</a><?php endif; ?>
<?php if ($flujo==='registro'): ?><div class="domain-note"><strong>Tu rol se asigna por tu correo</strong><span>@estudiante.cmd.edu.co → Estudiante</span><span>@profesor.cmd.edu.co → Profesor</span></div><p class="hint">Verifica tu correo y crea tu contraseña desde el enlace que recibirás. El enlace vence en 30 minutos.</p><?php endif; ?>
<button type="submit"><?= ['login'=>'Iniciar sesión','registro'=>'Enviar enlace de registro','recuperacion'=>'Enviar enlace de recuperación','confirmar'=>'Guardar contraseña'][$flujo] ?></button></form>
<?php endif; ?>
<?php if ($flujo==='login'): ?><p class="switch">¿Todavía no tienes cuenta? <a href="registro.php">Regístrate</a></p><?php else: ?><a class="back" href="login.php">← Volver a iniciar sesión</a><?php endif; ?>
</div><footer>¿Necesitas ayuda? Acércate a la biblioteca.</footer></section></main></body></html>
