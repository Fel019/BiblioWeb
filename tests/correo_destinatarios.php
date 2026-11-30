<?php
// Base desechable y transporte simulado: no carga la configuración de los portales.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../includes/circulacion.php';
require __DIR__.'/../includes/correo_cola.php';
require __DIR__.'/../includes/correo_destinos.php';
$db = new PDO('mysql:host=127.0.0.1;port=33318;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES=>false,
]);
$name = 'qa_correo_'.bin2hex(random_bytes(5));
$db->exec('CREATE DATABASE '.$name);
$db->exec('USE '.$name);
$original = getenv('MAIL_REQUEST_RECIPIENTS');
$mapaOriginal = getenv('MAIL_TEST_RECIPIENT_MAP');
$buzonOriginal = getenv('MAIL_TEST_RECIPIENT');
$checks = 0;
function comprobarCorreo(bool $condicion, string $mensaje): void {
    global $checks;
    if (!$condicion) throw new RuntimeException($mensaje);
    $checks++;
}
try {
    foreach (['001_estructura_inicial.sql','002_solicitudes_notificaciones.sql','004_destinatarios_correo.sql'] as $archivo) {
        $db->exec(file_get_contents(__DIR__.'/../database/migrations/'.$archivo));
    }
    $db->exec(file_get_contents(__DIR__.'/../database/migrations/004_destinatarios_correo.sql'));
    $q = $db->prepare('INSERT INTO usuarios (nombre,correo,password,rol,estado) VALUES (?,?,?,?,?)');
    foreach ([
        ['Administrador','admin@example.invalid','unused','administrador','activo'],
        ['Responsable','biblioteca@example.invalid','unused','bibliotecario','activo'],
        ['Otro gestor','otro@example.invalid','unused','bibliotecario','activo'],
        ['Estudiante','alumno@example.invalid','unused','alumno','activo'],
        ['Profesor','profesor@example.invalid','unused','profesor','activo'],
        ['Inactivo','inactivo@example.invalid','unused','administrador','inactivo'],
    ] as $usuario) $q->execute($usuario);
    $db->exec("INSERT INTO libros (titulo,autor,categoria,cantidad_total,disponible) VALUES ('Libro A','Autor','General',10,10),('Libro B','Autor','General',10,10)");

    putenv('MAIL_REQUEST_RECIPIENTS');
    comprobarCorreo(biblioDestinatariosSolicitudes() === null, 'Variable ausente conserva compatibilidad');
    putenv('MAIL_REQUEST_RECIPIENTS= BIBLIOTECA@example.invalid , biblioteca@example.invalid ');
    comprobarCorreo(biblioDestinatariosSolicitudes() === ['biblioteca@example.invalid'], 'Normaliza y elimina direcciones repetidas');
    $id = biblioSolicitar($db,4,1,1,7);
    comprobarCorreo((int)$db->query('SELECT COUNT(*) FROM notificaciones')->fetchColumn() === 4, 'Campana para solicitante y tres gestores activos');
    comprobarCorreo((int)$db->query('SELECT COUNT(*) FROM notificaciones WHERE usuario_id=6')->fetchColumn() === 0, 'Gestor inactivo excluido');
    $intentos = [];
    $fallo = function($to, $subject, $body, $aviso) use (&$intentos): bool {
        $intentos[] = $to;
        return $to !== 'biblioteca@example.invalid';
    };
    comprobarCorreo(biblioEnviarCola($db,$fallo,'https://example.invalid') === 1, 'Confirmación al alumno aun si falla el correo del responsable');
    comprobarCorreo($intentos === ['alumno@example.invalid','biblioteca@example.invalid'], 'Solo se intentan los dos destinatarios esperados');
    comprobarCorreo((int)$db->query("SELECT COUNT(*) FROM notificaciones WHERE correo_estado='omitido' AND intentos=0 AND leida IS NULL")->fetchColumn() === 2, 'Otros gestores conservan campana sin intentos de correo');
    comprobarCorreo((int)$db->query("SELECT COUNT(*) FROM notificaciones WHERE correo_estado='fallido' AND usuario_id=2")->fetchColumn() === 1, 'Fallo del responsable queda registrado');
    $enviados = [];
    $transporte = function($to, $subject, $body, $aviso) use (&$enviados): bool {
        $enviados[] = ['correo'=>$to,'aviso'=>$aviso];
        return true;
    };
    comprobarCorreo(biblioEnviarCola($db,$transporte,'https://example.invalid') === 0, 'Respeta la espera antes de reintentar');
    $db->exec("UPDATE notificaciones SET proximo_intento=NULL WHERE correo_estado='fallido'");
    comprobarCorreo(biblioEnviarCola($db,$transporte,'https://example.invalid') === 1, 'Reintento del responsable');
    comprobarCorreo(biblioEnviarCola($db,$transporte,'https://example.invalid') === 0, 'No repite aceptados ni omitidos');
    comprobarCorreo((int)$db->query('SELECT COUNT(*) FROM notificaciones WHERE leida IS NOT NULL')->fetchColumn() === 0, 'Enviar u omitir no marca la campana como leída');

    biblioCambiar($db,$id,'aprobar',1);
    biblioCambiar($db,$id,'entregar',1);
    $vencida = biblioSolicitar($db,5,1,1,7);
    biblioCambiar($db,$vencida,'aprobar',1);
    $db->exec('UPDATE solicitudes SET recoger_antes=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 SECOND) WHERE id='.$vencida);
    biblioVencer($db);
    $rechazada = biblioSolicitar($db,4,2,1,7);
    biblioCambiar($db,$rechazada,'rechazar',1,'Motivo de prueba');
    $enviados = [];
    comprobarCorreo(biblioEnviarCola($db,$transporte,'https://example.invalid') === 9, 'Conserva todos los cambios de estado y solo dos avisos a gestores seleccionados');
    foreach (['pendiente','aprobada','entregada','rechazada','vencida'] as $evento) {
        $q = $db->prepare("SELECT COUNT(*) FROM notificaciones WHERE evento=? AND usuario_id IN (4,5) AND correo_estado='aceptado'");
        $q->execute([$evento]);
        comprobarCorreo((int)$q->fetchColumn() > 0, 'Conserva correo del solicitante: '.$evento);
    }
    comprobarCorreo(count(array_filter($enviados,fn($e)=>$e['correo']==='biblioteca@example.invalid')) === 2, 'Un correo de gestor por solicitud nueva');

    putenv('MAIL_REQUEST_RECIPIENTS=');
    comprobarCorreo(biblioDestinatariosSolicitudes() === [], 'Lista vacía explícita');
    biblioSolicitar($db,5,2,1,7);
    $enviados = [];
    comprobarCorreo(biblioEnviarCola($db,$transporte,'https://example.invalid') === 1, 'Lista vacía conserva únicamente correo al solicitante');
    comprobarCorreo($enviados[0]['correo'] === 'profesor@example.invalid', 'Lista vacía no afecta al profesor solicitante');

    putenv('MAIL_REQUEST_RECIPIENTS=biblioteca@example.invalid');
    biblioSolicitar($db,4,2,1,7);
    $db->exec("UPDATE usuarios SET rol='alumno' WHERE id=2");
    comprobarCorreo(biblioEnviarCola($db,$transporte,'https://example.invalid') === 1, 'Un responsable que pierde el rol ya no recibe avisos de gestión');
    $db->exec("UPDATE usuarios SET rol='bibliotecario' WHERE id=2");

    putenv('MAIL_REQUEST_RECIPIENTS=correo-no-valido');
    $antes = count($enviados);
    $invalido = false;
    try { biblioEnviarCola($db,$transporte,'https://example.invalid'); }
    catch (RuntimeException $e) { $invalido = str_contains($e->getMessage(),'MAIL_REQUEST_RECIPIENTS'); }
    comprobarCorreo($invalido && count($enviados) === $antes, 'Configuración inválida no envía correos');

    putenv('MAIL_REQUEST_RECIPIENTS');
    biblioSolicitar($db,5,1,1,7);
    comprobarCorreo(biblioEnviarCola($db,$transporte,'https://example.invalid') === 4, 'Variable ausente conserva envío anterior a tres gestores y solicitante');
    comprobarCorreo(biblioEnviarCola($db,$transporte,'https://example.invalid') === 0, 'Cambiar la selección no reactiva avisos históricos');

    putenv('MAIL_TEST_RECIPIENT_MAP');
    putenv('MAIL_TEST_RECIPIENT=pruebas@example.invalid');
    comprobarCorreo(biblioResolverDestinoCorreo('testing')('otro@example.invalid') === 'pruebas@example.invalid', 'Sin mapa se conserva la redirección anterior');
    $mapa = [
        'admin@example.invalid'=>'uno@example.invalid',
        'biblioteca@example.invalid'=>'dos@example.invalid',
        'otro@example.invalid'=>'tres@example.invalid',
        'nuevo-alumno@example.invalid'=>'alumno-real@example.invalid',
    ];
    putenv('MAIL_TEST_RECIPIENT_MAP='.json_encode($mapa));
    $resolver = biblioResolverDestinoCorreo('testing');
    comprobarCorreo($resolver(' ADMIN@example.invalid ') === 'uno@example.invalid', 'Resuelve cada cuenta sin depender de mayúsculas');
    comprobarCorreo($resolver('no-elegido@example.invalid') === null, 'Una cuenta no elegida no se redirige al buzón central');
    comprobarCorreo(biblioResolverDestinoCorreo('production')('admin@example.invalid') === 'admin@example.invalid', 'Producción no usa destinos de pruebas');
    $q = $db->prepare('INSERT INTO usuarios (nombre,correo,password,rol) VALUES (?,?,?,?)');
    $q->execute(['Cuenta ficticia','ficticio@example.invalid','unused','administrador']);
    $ficticio = (int)$db->lastInsertId();
    $q->execute(['Nuevo alumno','nuevo-alumno@example.invalid','unused','alumno']);
    $nuevoAlumno = (int)$db->lastInsertId();
    $cuentasAntes = $db->query('SELECT id,correo,rol FROM usuarios ORDER BY id')->fetchAll();
    $nueva = biblioSolicitar($db,$nuevoAlumno,1,1,7);
    $distribuidos = [];
    $individual = function($to,$subject,$body,$aviso,$origen) use (&$distribuidos): bool {
        $distribuidos[] = ['destino'=>$to,'origen'=>$origen];
        return true;
    };
    comprobarCorreo(biblioEnviarCola($db,$individual,'https://example.invalid',50,$resolver) === 4, 'Una solicitud distribuye tres avisos de gestores y una confirmación');
    $destinos = array_column($distribuidos,'destino');
    sort($destinos);
    $esperados = array_values($mapa);
    sort($esperados);
    comprobarCorreo($destinos === $esperados, 'Cada bandeja elegida recibe solo su mensaje');
    comprobarCorreo(count(array_unique($destinos)) === 4, 'Los mensajes no se concentran en el buzón de pruebas');
    comprobarCorreo($distribuidos[0]['origen'] === 'nuevo-alumno@example.invalid', 'Conserva el destinatario original para la etiqueta de pruebas');
    comprobarCorreo((int)$db->query("SELECT COUNT(*) FROM notificaciones WHERE solicitud_id=$nueva AND usuario_id=$ficticio AND correo_estado='omitido' AND leida IS NULL AND intentos=0")->fetchColumn() === 1, 'Cuenta ficticia conserva solo el aviso de la campana');
    comprobarCorreo($cuentasAntes === $db->query('SELECT id,correo,rol FROM usuarios ORDER BY id')->fetchAll(), 'No modifica accesos ni roles');
    comprobarCorreo(biblioEnviarCola($db,$individual,'https://example.invalid',50,$resolver) === 0, 'Procesar de nuevo no repite los envíos distribuidos');
    foreach (['','[]','null','{"admin@example.invalid":"invalido"}','{"malo":"uno@example.invalid"}','{"ADMIN@example.invalid":"uno@example.invalid","admin@example.invalid":"dos@example.invalid"}'] as $mapaInvalido) {
        putenv('MAIL_TEST_RECIPIENT_MAP='.$mapaInvalido);
        $rechazado = false;
        try { biblioResolverDestinoCorreo('testing'); }
        catch (RuntimeException $e) { $rechazado = true; }
        comprobarCorreo($rechazado, 'Rechaza configuración de destinos inválida');
    }
    putenv('MAIL_TEST_RECIPIENT_MAP={}');
    comprobarCorreo(biblioResolverDestinoCorreo('testing')('admin@example.invalid') === null, 'Mapa vacío omite envíos sin activar la redirección masiva');
    echo "$checks comprobaciones correctas. Ningún correo real enviado.\n";
} finally {
    $db->exec('DROP DATABASE '.$name);
    putenv($original === false ? 'MAIL_REQUEST_RECIPIENTS' : 'MAIL_REQUEST_RECIPIENTS='.$original);
    putenv($mapaOriginal === false ? 'MAIL_TEST_RECIPIENT_MAP' : 'MAIL_TEST_RECIPIENT_MAP='.$mapaOriginal);
    putenv($buzonOriginal === false ? 'MAIL_TEST_RECIPIENT' : 'MAIL_TEST_RECIPIENT='.$buzonOriginal);
}
