<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/../includes/acceso.php';
$db=new PDO('mysql:host=127.0.0.1;port=33318;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$name='qa_acceso_'.bin2hex(random_bytes(5)); $db->exec('CREATE DATABASE '.$name); $db->exec('USE '.$name); $checks=0;
function okAcceso($v,$s){global $checks;if(!$v)throw new RuntimeException($s);$checks++;}
function rechazaAcceso(callable $f){try{$f();return false;}catch(DomainException $e){return true;}}
try {
 foreach(['001_estructura_inicial.sql','003_acceso_publico.sql'] as $f) $db->exec(file_get_contents(__DIR__.'/../database/migrations/'.$f));
 $db->exec(file_get_contents(__DIR__.'/../database/migrations/003_acceso_publico.sql'));
 foreach(['estudiante'=>'alumno','profesor'=>'profesor'] as $d=>$r) {
  $correo='persona@'.$d.'.cmd.edu.co'; okAcceso(accesoRol($correo)===$r,'Rol exacto');
  $t=accesoEmitir($db,'registro',$correo,'Persona de prueba');
  okAcceso((int)$db->query('SELECT COUNT(*) FROM usuarios')->fetchColumn()===array_search($d,['estudiante','profesor']), 'No crear usuario antes de verificar');
  okAcceso(accesoToken($db,$t)!==null,'Token vigente');
  okAcceso(rechazaAcceso(fn()=>accesoCompletar($db,$t,'corta')),'Rechazar contraseña corta');
  accesoCompletar($db,$t,'Frase segura de prueba 2026');
  $u=accesoAutenticar($db,$correo,'Frase segura de prueba 2026'); okAcceso($u && $u['rol']===$r,'Activación con rol de dominio');
  okAcceso(rechazaAcceso(fn()=>accesoCompletar($db,$t,'Otra frase segura 2026')),'Token no reutilizable');
 }
 foreach(['x@estudiante.cmd.edu.co.evil.test','x@cmd.edu.co','x@administrador.cmd.edu.co','x@gmail.com','x@administrativo.cmd.edu.co'] as $c) okAcceso(rechazaAcceso(fn()=>accesoRol($c)),'Dominio no permitido');
 okAcceso(accesoRol('USER@PROFESOR.CMD.EDU.CO')==='profesor','Dominio insensible a mayúsculas');
 $mail='persona@estudiante.cmd.edu.co';
 $old=accesoEmitir($db,'recuperacion',$mail); $new=accesoEmitir($db,'recuperacion',$mail);
 okAcceso(accesoToken($db,$old)===null,'Reenvío invalida enlace anterior');
 $db->prepare('UPDATE acceso_tokens SET vence=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 SECOND) WHERE token_hash=?')->execute([hash('sha256',$new)]);
 okAcceso(rechazaAcceso(fn()=>accesoCompletar($db,$new,'Otra frase segura 2026')),'Caducidad');
 $token=accesoEmitir($db,'recuperacion',$mail); accesoCompletar($db,$token,'Nueva frase de acceso 2026');
 okAcceso(accesoAutenticar($db,$mail,'Frase segura de prueba 2026')===null,'Clave anterior invalidada');
 okAcceso(accesoAutenticar($db,$mail,'Nueva frase de acceso 2026')!==null,'Nueva clave válida');
 okAcceso(rechazaAcceso(fn()=>accesoCompletar($db,$token,'Tercera frase segura 2026')),'Recuperación de un solo uso');
 okAcceso(accesoEmitir($db,'recuperacion','nadie@example.invalid')===null,'Correo desconocido sin token');
 $db->prepare("INSERT INTO usuarios(nombre,correo,password,rol) VALUES ('Legacy','legacy@example.invalid',?,'administrador')")->execute([md5('fixture-legacy')]);
 okAcceso(accesoAutenticar($db,'legacy@example.invalid','fixture-legacy')!==null,'Login MD5 compatible');
 okAcceso(password_verify('fixture-legacy',$db->query("SELECT password FROM usuarios WHERE correo='legacy@example.invalid'")->fetchColumn()),'Migrar hash al iniciar sesión');
 $db->exec("UPDATE usuarios SET estado='inactivo' WHERE correo='legacy@example.invalid'");
 okAcceso(accesoAutenticar($db,'legacy@example.invalid','fixture-legacy')===null,'Inactivo no entra');
 okAcceso(accesoEmitir($db,'recuperacion','legacy@example.invalid')===null,'Inactivo no recupera acceso');
 okAcceso(accesoLimite($db,'prueba',2,900) && accesoLimite($db,'prueba',2,900) && !accesoLimite($db,'prueba',2,900),'Límite persistente');
 okAcceso(accesoToken($db,str_repeat('a',64))===null,'Token ajeno inválido');
 // Simular una base anterior para comprobar que el rol retirado no recupera acceso.
 $db->exec("ALTER TABLE usuarios MODIFY rol ENUM('administrador','bibliotecario','alumno','profesor','administrativo') NOT NULL DEFAULT 'alumno'");
 $db->prepare("INSERT INTO usuarios(nombre,correo,password,rol) VALUES ('Rol retirado','retirado@example.invalid',?,'administrativo')")->execute([accesoPassword('Frase de prueba retirada 2026')]);
 okAcceso(accesoAutenticar($db,'retirado@example.invalid','Frase de prueba retirada 2026')===null,'Rol retirado no inicia sesión');
 okAcceso(accesoEmitir($db,'recuperacion','retirado@example.invalid')===null,'Rol retirado no obtiene recuperación');
 echo "$checks comprobaciones de acceso correctas. Sin correos externos.\n";
}finally{$db->exec('DROP DATABASE '.$name);}
