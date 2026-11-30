<?php
/** Sin configurar conserva el envío anterior; una lista vacía deja solo la campana para gestores. */
function biblioDestinatariosSolicitudes(): ?array {
    $valor = getenv('MAIL_REQUEST_RECIPIENTS');
    if ($valor === false) return null;
    if (trim($valor) === '') return [];
    $correos = [];
    foreach (explode(',', $valor) as $correo) {
        $correo = strtolower(trim($correo));
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('MAIL_REQUEST_RECIPIENTS debe contener correos válidos separados por comas.');
        }
        $correos[] = $correo;
    }
    return array_values(array_unique($correos));
}

/** El transporte devuelve true cuando el servidor acepta el mensaje, no cuando se entrega. */
function biblioEnviarCola(PDO $db, callable $transporte, string $baseUrl, int $max = 50, ?callable $resolverDestino = null): int {
    if (!filter_var($baseUrl,FILTER_VALIDATE_URL) || parse_url($baseUrl,PHP_URL_SCHEME)!=='https') throw new RuntimeException('APP_URL debe ser una URL HTTPS válida.');
    $responsables = biblioDestinatariosSolicitudes();
    if (!(int)$db->query("SELECT GET_LOCK('biblioweb_correo_worker',0)")->fetchColumn()) return 0;
    $enviados=0;
    try {
        $q=$db->query("SELECT n.*,u.correo,u.estado AS usuario_estado,u.rol AS usuario_rol FROM notificaciones n JOIN usuarios u ON u.id=n.usuario_id WHERE n.correo_estado IN ('pendiente','fallido') AND n.intentos<5 AND (n.proximo_intento IS NULL OR n.proximo_intento<=UTC_TIMESTAMP()) ORDER BY n.id LIMIT ".max(1,min(200,$max)));
        foreach ($q->fetchAll() as $n) {
            $destino = $resolverDestino ? $resolverDestino($n['correo']) : $n['correo'];
            if ($destino === null || ($n['evento'] === 'nueva' && $responsables !== null &&
                (!in_array($n['usuario_rol'], ['administrador','bibliotecario'], true) ||
                 !in_array(strtolower(trim($n['correo'])), $responsables, true)))) {
                $db->prepare("UPDATE notificaciones SET correo_estado='omitido',correo_error=NULL,proximo_intento=NULL WHERE id=?")->execute([$n['id']]);
                continue;
            }
            // Reclamar antes de enviar: si el proceso muere, esperar diez minutos antes de reintentar.
            $db->prepare('UPDATE notificaciones SET intentos=intentos+1,proximo_intento=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 10 MINUTE) WHERE id=?')->execute([$n['id']]);
            try {
                if ($n['usuario_estado']!=='activo' || !filter_var($n['correo'],FILTER_VALIDATE_EMAIL) || !filter_var($destino,FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Destinatario inactivo o correo inválido.');
                $texto=$n['mensaje']."\n\nConsulta tu solicitud: ".rtrim($baseUrl,'/').'/solicitudes.php?estado=&id='.(int)$n['solicitud_id'];
                if (!$transporte($destino,'BiblioWeb · Actualización de solicitud',$texto,(int)$n['id'],$n['correo'])) throw new RuntimeException('El servicio de correo no aceptó el mensaje.');
                $db->prepare("UPDATE notificaciones SET correo_estado='aceptado',correo_error=NULL,proximo_intento=NULL WHERE id=?")->execute([$n['id']]); $enviados++;
            } catch (Throwable $e) {
                $db->prepare("UPDATE notificaciones SET correo_estado='fallido',correo_error=? WHERE id=?")->execute([mb_substr($e->getMessage(),0,255),$n['id']]);
            }
        }
    } finally { $db->query("SELECT RELEASE_LOCK('biblioweb_correo_worker')"); }
    return $enviados;
}
