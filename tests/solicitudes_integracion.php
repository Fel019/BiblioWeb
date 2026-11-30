<?php
// Base nueva y desechable; no carga configuración ni credenciales de los portales.
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/../includes/circulacion.php';
require __DIR__.'/../includes/correo_cola.php';
$db=new PDO('mysql:host=127.0.0.1;port=33318;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$name='qa_solicitudes_'.bin2hex(random_bytes(5));
$db->exec('CREATE DATABASE '.$name); $db->exec('USE '.$name);
$ok=0;
function comprobar($cond,$msg) { global $ok; if (!$cond) throw new RuntimeException($msg); $ok++; }
function denegado(callable $fn) { try { $fn(); } catch (DomainException $e) { return true; } return false; }
try {
    foreach (['001_estructura_inicial.sql','002_solicitudes_notificaciones.sql'] as $f) $db->exec(file_get_contents(__DIR__.'/../database/migrations/'.$f));
    // Migración repetible.
    $db->exec(file_get_contents(__DIR__.'/../database/migrations/002_solicitudes_notificaciones.sql'));
    $q=$db->prepare('INSERT INTO usuarios (nombre,correo,password,rol) VALUES (?,?,?,?)');
    foreach (['administrador','alumno','profesor'] as $r) $q->execute([$r,$r.'@example.invalid','unused',$r]);
    $db->exec("INSERT INTO libros (titulo,autor,categoria,cantidad_total,disponible) VALUES ('Libro A','Autor','General',3,3),('Libro B','Autor','General',1,1)");
    $stock=fn()=>(int)$db->query('SELECT disponible FROM libros WHERE id=1')->fetchColumn();
    comprobar(denegado(fn()=>biblioSolicitar($db,2,1,0,7)),'Cantidad cero');
    comprobar(denegado(fn()=>biblioSolicitar($db,2,1,1,31)),'Plazo inválido');
    $id=biblioSolicitar($db,2,1,2,7);
    comprobar($stock()===3,'Pendiente no reserva');
    comprobar((int)$db->query('SELECT COUNT(*) FROM notificaciones')->fetchColumn()===2,'Avisos a solicitante y administrador');
    comprobar(denegado(fn()=>biblioSolicitar($db,2,1,1,7)),'Solicitud duplicada');
    comprobar(denegado(fn()=>biblioCambiar($db,$id,'aprobar',3)),'Docente no puede aprobar');
    biblioCambiar($db,$id,'aprobar',1); comprobar($stock()===1,'Reserva descuenta');
    comprobar(denegado(fn()=>biblioCambiar($db,$id,'aprobar',1)),'No aprobar dos veces');
    comprobar($stock()===1,'Segundo intento no descuenta');
    $otro=biblioSolicitar($db,3,1,1,7);
    $db->exec('UPDATE libros SET disponible=0 WHERE id=1');
    comprobar(denegado(fn()=>biblioCambiar($db,$otro,'aprobar',1)),'Sin stock');
    comprobar($db->query('SELECT estado FROM solicitudes WHERE id='.$otro)->fetchColumn()==='pendiente','Rollback mantiene estado');
    $db->exec('UPDATE libros SET disponible=1 WHERE id=1');
    comprobar(denegado(fn()=>biblioCambiar($db,$otro,'rechazar',1,'')),'Rechazo requiere motivo');
    biblioCambiar($db,$otro,'rechazar',1,'No cumple los requisitos'); comprobar($stock()===1,'Rechazar no cambia stock');
    biblioCambiar($db,$id,'entregar',1); comprobar($stock()===1,'Entregar no descuenta dos veces');
    comprobar(denegado(fn()=>biblioCambiar($db,$id,'entregar',1)),'Entrega idempotente');
    comprobar((int)$db->query('SELECT COUNT(*) FROM prestamos')->fetchColumn()===1,'Un único préstamo');
    comprobar(biblioOcupados($db,2)===2,'Entrega sustituye reserva en límite');
    comprobar(denegado(fn()=>biblioSolicitar($db,2,1,2,7)),'Límite préstamos activos');
    $reserva=biblioSolicitar($db,3,1,1,7); biblioCambiar($db,$reserva,'aprobar',1);
    $db->exec("UPDATE solicitudes SET recoger_antes=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 SECOND) WHERE id=$reserva");
    comprobar(denegado(fn()=>biblioCambiar($db,$reserva,'entregar',1)),'No entrega vencida');
    biblioVencer($db); comprobar($stock()===1,'Vencimiento restaura'); biblioVencer($db); comprobar($stock()===1,'Vencimiento repetido no restaura dos veces');
    $fail=biblioEnviarCola($db,fn()=>false,'https://example.invalid'); comprobar($fail===0,'Fallo correo');
    comprobar((int)$db->query("SELECT COUNT(*) FROM notificaciones WHERE correo_estado='fallido'")->fetchColumn()>0,'Fallo registrado');
    $db->exec('UPDATE notificaciones SET proximo_intento=NULL');
    $n=(int)$db->query('SELECT COUNT(*) FROM notificaciones')->fetchColumn();
    comprobar(biblioEnviarCola($db,fn()=>true,'https://example.invalid')===$n,'Reintento exitoso');
    comprobar(biblioEnviarCola($db,fn()=>true,'https://example.invalid')===0,'No repetir correos aceptados');
    comprobar((int)$db->query('SELECT COUNT(*) FROM notificaciones WHERE leida IS NOT NULL')->fetchColumn()===0,'Enviar correo no marca leída');
    echo "$ok comprobaciones correctas. Ningún correo real enviado.\n";
} finally { $db->exec('DROP DATABASE '.$name); }
