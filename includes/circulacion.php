<?php
// Todas las fechas nuevas se almacenan en UTC.
function biblioLimite(): int { return max(1, (int) (getenv('LOAN_MAX_COPIES') ?: 3)); }
function biblioUsuario(PDO $db, int $id, bool $gestor = false): array {
    $q = $db->prepare('SELECT * FROM usuarios WHERE id=? FOR UPDATE');
    $q->execute([$id]); $u = $q->fetch();
    $roles = $gestor ? ['administrador','bibliotecario'] : ['alumno','profesor'];
    if (!$u || $u['estado'] !== 'activo' || !in_array($u['rol'], $roles, true)) {
        throw new DomainException('La cuenta no está autorizada para esta operación.');
    }
    return $u;
}
function biblioOcupados(PDO $db, int $id): int {
    $q = $db->prepare("SELECT COALESCE(SUM(cantidad),0) FROM prestamos WHERE usuario_id=? AND estado='prestado'");
    $q->execute([$id]); $n = (int)$q->fetchColumn();
    $q = $db->prepare("SELECT COALESCE(SUM(cantidad),0) FROM solicitudes WHERE usuario_id=? AND estado='aprobada'");
    $q->execute([$id]); return $n + (int)$q->fetchColumn();
}
function biblioAviso(PDO $db, int $usuario, int $solicitud, string $evento, string $texto): void {
    $q = $db->prepare('INSERT INTO notificaciones (usuario_id,solicitud_id,evento,mensaje,creada) VALUES (?,?,?,?,UTC_TIMESTAMP())');
    $q->execute([$usuario,$solicitud,$evento,$texto]);
}
function biblioInventario(PDO $db, int $libro, int $delta): void {
    $q = $db->prepare('SELECT disponible,cantidad_total FROM libros WHERE id=? FOR UPDATE');
    $q->execute([$libro]); $l = $q->fetch();
    if (!$l || (int)$l['disponible'] + $delta < 0 || (int)$l['disponible'] + $delta > (int)$l['cantidad_total']) {
        throw new DomainException('No hay existencias suficientes o el inventario requiere revisión.');
    }
    $n = (int)$l['disponible'] + $delta;
    $q = $db->prepare('UPDATE libros SET disponible=?,estado=? WHERE id=?');
    $q->execute([$n,$n > 0 ? 'Disponible' : 'No_disponible',$libro]);
}
function biblioSolicitar(PDO $db, int $usuario, int $libro, int $cantidad, int $dias): int {
    if ($cantidad < 1 || $cantidad > biblioLimite() || $dias < 1 || $dias > 30) {
        throw new DomainException('Selecciona una cantidad válida y un plazo entre 1 y 30 días.');
    }
    $db->beginTransaction();
    try {
        $u = biblioUsuario($db,$usuario);
        if (biblioOcupados($db,$usuario) + $cantidad > biblioLimite()) throw new DomainException('Superas el límite de ejemplares entre reservas y préstamos activos.');
        $q = $db->prepare("SELECT id FROM solicitudes WHERE usuario_id=? AND libro_id=? AND estado IN ('pendiente','aprobada')");
        $q->execute([$usuario,$libro]);
        if ($q->fetchColumn()) throw new DomainException('Ya tienes una solicitud pendiente o una reserva para este libro.');
        $q = $db->prepare('SELECT titulo,disponible FROM libros WHERE id=?'); $q->execute([$libro]); $l = $q->fetch();
        if (!$l || (int)$l['disponible'] < $cantidad) throw new DomainException('El libro no tiene suficientes ejemplares disponibles.');
        $q = $db->prepare('INSERT INTO solicitudes (usuario_id,libro_id,cantidad,dias_prestamo,creada) VALUES (?,?,?,?,UTC_TIMESTAMP())');
        $q->execute([$usuario,$libro,$cantidad,$dias]); $id = (int)$db->lastInsertId();
        biblioAviso($db,$usuario,$id,'pendiente','Tu solicitud de «'.$l['titulo'].'» está pendiente de revisión.');
        $gestores = $db->query("SELECT id FROM usuarios WHERE estado='activo' AND rol IN ('administrador','bibliotecario')")->fetchAll();
        foreach ($gestores as $g) biblioAviso($db,(int)$g['id'],$id,'nueva',$u['nombre'].' solicitó '.$cantidad.' ejemplar(es) de «'.$l['titulo'].'».');
        $db->commit(); return $id;
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
}
function biblioCambiar(PDO $db, int $id, string $accion, ?int $actor = null, string $motivo = ''): void {
    if (!in_array($accion,['aprobar','rechazar','entregar','vencer'],true)) throw new DomainException('Acción inválida.');
    $db->beginTransaction();
    try {
        if ($accion !== 'vencer') biblioUsuario($db,(int)$actor,true);
        // Serializar todas las operaciones de un solicitante antes de bloquear su solicitud.
        $q = $db->prepare('SELECT usuario_id FROM solicitudes WHERE id=?'); $q->execute([$id]); $uid = $q->fetchColumn();
        if (!$uid) throw new DomainException('Solicitud no encontrada.');
        $q = $db->prepare('SELECT estado,rol FROM usuarios WHERE id=? FOR UPDATE'); $q->execute([$uid]); $u=$q->fetch();
        $q = $db->prepare('SELECT *, recoger_antes <= UTC_TIMESTAMP() AS expirada FROM solicitudes WHERE id=? FOR UPDATE');
        $q->execute([$id]); $s=$q->fetch();
        $q = $db->prepare('SELECT titulo FROM libros WHERE id=?'); $q->execute([$s['libro_id']]); $titulo=$q->fetchColumn();
        if ($accion === 'vencer') {
            if ($s['estado'] !== 'aprobada' || !$s['expirada']) { $db->commit(); return; }
            biblioInventario($db,(int)$s['libro_id'],(int)$s['cantidad']);
            $db->prepare("UPDATE solicitudes SET estado='vencida' WHERE id=?")->execute([$id]);
            biblioAviso($db,(int)$uid,$id,'vencida','Venció el plazo de recogida de «'.$titulo.'». El ejemplar vuelve a estar disponible.');
        } elseif ($accion === 'aprobar' || $accion === 'rechazar') {
            if ($s['estado'] !== 'pendiente') throw new DomainException('Esta solicitud ya fue revisada.');
            if ($accion === 'rechazar') {
                $motivo=trim($motivo);
                if ($motivo === '' || mb_strlen($motivo)>1000) throw new DomainException('Indica un motivo de rechazo de 1 a 1000 caracteres.');
                $db->prepare("UPDATE solicitudes SET estado='rechazada',motivo=?,revisada=UTC_TIMESTAMP(),revisor_id=? WHERE id=?")->execute([$motivo,$actor,$id]);
                biblioAviso($db,(int)$uid,$id,'rechazada','Solicitud de «'.$titulo.'» rechazada. Motivo: '.$motivo);
            } else {
                if ($u['estado'] !== 'activo' || !in_array($u['rol'],['alumno','profesor'],true)) throw new DomainException('El solicitante ya no está habilitado.');
                if (biblioOcupados($db,(int)$uid)+(int)$s['cantidad']>biblioLimite()) throw new DomainException('El usuario supera el límite de ejemplares activos. Puedes rechazar indicando este motivo.');
                biblioInventario($db,(int)$s['libro_id'],-(int)$s['cantidad']);
                $db->prepare("UPDATE solicitudes SET estado='aprobada',revisada=UTC_TIMESTAMP(),recoger_antes=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 24 HOUR),revisor_id=? WHERE id=?")->execute([$actor,$id]);
                $q=$db->prepare('SELECT recoger_antes FROM solicitudes WHERE id=?'); $q->execute([$id]);
                biblioAviso($db,(int)$uid,$id,'aprobada','Solicitud de «'.$titulo.'» aprobada. Recoge el libro antes de '.biblioFecha($q->fetchColumn()).' (hora de Bogotá).');
            }
        } else {
            if ($s['estado'] !== 'aprobada' || $s['expirada']) throw new DomainException('La reserva no está aprobada o su plazo venció.');
            if ($u['estado'] !== 'activo') throw new DomainException('La cuenta del solicitante está inactiva.');
            $hoy=new DateTimeImmutable('now',new DateTimeZone('America/Bogota'));
            $q=$db->prepare("INSERT INTO prestamos (usuario_id,libro_id,cantidad,fecha_prestamo,fecha_devolucion,estado) VALUES (?,?,?,?,?,'prestado')");
            $q->execute([$uid,$s['libro_id'],$s['cantidad'],$hoy->format('Y-m-d'),$hoy->modify('+'.(int)$s['dias_prestamo'].' days')->format('Y-m-d')]);
            $pid=$db->lastInsertId();
            $db->prepare("UPDATE solicitudes SET estado='entregada',prestamo_id=?,revisor_id=? WHERE id=?")->execute([$pid,$actor,$id]);
            biblioAviso($db,(int)$uid,$id,'entregada','Se registró la entrega de «'.$titulo.'». Consulta la fecha de devolución en Mis préstamos.');
        }
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
}
function biblioVencer(PDO $db): void {
    $ids=$db->query("SELECT id FROM solicitudes WHERE estado='aprobada' AND recoger_antes<=UTC_TIMESTAMP() ORDER BY id LIMIT 200")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) biblioCambiar($db,(int)$id,'vencer');
}
function biblioFecha(?string $fecha): string {
    return $fecha ? (new DateTimeImmutable($fecha,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('America/Bogota'))->format('d/m/Y H:i') : '—';
}
