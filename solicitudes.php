<?php
require 'conexion.php'; require 'includes/solicitudes_web.php';
$u=biblioSesion($conn); $gestor=in_array($u['rol'],['administrador','bibliotecario'],true);
biblioVencer($conn); $error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    biblioCsrf();
    if (!$gestor) { http_response_code(403); exit('Acceso denegado.'); }
    try {
        $accion=(string)($_POST['accion']??'');
        if (!in_array($accion,['aprobar','rechazar','entregar'],true)) throw new DomainException('Acción inválida.');
        biblioCambiar($conn,(int)($_POST['id']??0),$accion,(int)$u['id'],(string)($_POST['motivo']??''));
        header('Location: solicitudes.php?guardado=1'); exit;
    } catch (DomainException $e) { $error=$e->getMessage(); }
    catch (Throwable $e) { error_log('Solicitud: '.$e->getMessage()); $error='No se pudo completar la operación. Recarga y revisa su estado antes de reintentar.'; }
}
$estados=['pendiente','aprobada','rechazada','entregada','vencida'];
$estado=(string)($_GET['estado']??($gestor?'pendiente':''));
$where=[]; $params=[];
if (!$gestor) { $where[]='s.usuario_id=?'; $params[]=$u['id']; }
if (in_array($estado,$estados,true)) { $where[]='s.estado=?'; $params[]=$estado; }
if (isset($_GET['id'])) { $where[]='s.id=?'; $params[]=(int)$_GET['id']; }
$pagina=max(1,(int)($_GET['pagina']??1)); $offset=($pagina-1)*30;
$base=' FROM solicitudes s JOIN usuarios u ON u.id=s.usuario_id JOIN libros l ON l.id=s.libro_id'.($where?' WHERE '.implode(' AND ',$where):'');
$q=$conn->prepare('SELECT COUNT(*)'.$base); $q->execute($params); $total=(int)$q->fetchColumn();
$q=$conn->prepare('SELECT s.*,u.nombre,u.correo,l.titulo'.$base.' ORDER BY s.id DESC LIMIT 30 OFFSET '.$offset); $q->execute($params); $filas=$q->fetchAll();
if (!$gestor) { require __DIR__.'/includes/solicitudes_lector.php'; exit; }
biblioCabecera($gestor?'Gestionar solicitudes':'Mis solicitudes', false);
?>
<section class="workspace-heading solicitudes-heading">
<div><h1><?= $gestor?'Gestionar solicitudes':'Mis solicitudes' ?></h1><p>Revisa las solicitudes de libros y acompaña cada paso hasta la entrega.</p></div>
<span class="workspace-tag"><i class="fa-solid fa-clipboard-list" aria-hidden="true"></i> Solicitudes de libros</span>
</section>
<?php if ($error): ?><p role="alert" class="error"><?= biblioEscape($error) ?></p><?php endif; ?>
<?php if (isset($_GET['guardado'])): ?><p role="status" class="ok">Cambio guardado. El aviso está disponible en el portal y pendiente de envío por correo.</p><?php endif; ?>
<div class="solicitudes-layout">
<aside class="solicitudes-sidebar" aria-label="Filtros y seguimiento">
<section class="card solicitudes-filtro"><h2><i class="fa-solid fa-filter" aria-hidden="true"></i> Filtrar solicitudes</h2>
<form method="get"><label for="estado">Estado de la solicitud</label><select name="estado" id="estado"><option value="">Todos los estados</option><?php foreach ($estados as $e): ?><option <?= $estado===$e?'selected':'' ?> value="<?= $e ?>"><?= ucfirst($e) ?></option><?php endforeach; ?></select><button class="solicitudes-primary"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Aplicar filtro</button></form>
<a class="solicitudes-clear" href="solicitudes.php?estado=">Ver todas las solicitudes</a></section>
<section class="card solicitudes-ayuda"><span class="solicitudes-ayuda-icon"><i class="fa-regular fa-clock" aria-hidden="true"></i></span><h2>24 horas para recoger</h2><p>Al aprobar una solicitud, los ejemplares quedan reservados. El préstamo comienza cuando confirmas la entrega.</p><small>Las fechas se muestran en hora de Bogotá.</small></section>
<section class="card solicitudes-accesos"><h2>Accesos rápidos</h2><a href="<?= $gestor?'prestamos.php':'prestamos_usuario.php' ?>"><i class="fa-solid fa-book-open" aria-hidden="true"></i> Ver préstamos <span aria-hidden="true">→</span></a><?php if ($gestor): ?><a href="correos.php"><i class="fa-regular fa-envelope" aria-hidden="true"></i> Envíos de correo <span aria-hidden="true">→</span></a><?php else: ?><a href="realizar_prestamo.php">Solicitar un libro <span aria-hidden="true">→</span></a><?php endif; ?></section>
</aside>
<section class="card solicitudes-listado" aria-label="Listado de solicitudes">
<div class="solicitudes-listado-heading"><div><h2><i class="fa-solid fa-clipboard-list" aria-hidden="true"></i> <?= in_array($estado,$estados,true)?'Solicitudes '.biblioEscape($estado).'s':'Todas las solicitudes' ?></h2><p>Consulta los detalles y el estado de cada solicitud.</p></div><span class="solicitudes-total"><?= $total ?> resultado<?= $total===1?'':'s' ?></span></div>
<?php foreach ($filas as $s): ?><article class="solicitud-item" id="solicitud-<?= (int)$s['id'] ?>">
<div class="solicitud-item-heading"><div><small>Solicitud #<?= (int)$s['id'] ?></small><h3><?= biblioEscape($s['titulo']) ?></h3></div><span class="solicitud-estado estado-<?= biblioEscape($s['estado']) ?>"><?= ucfirst($s['estado']) ?></span></div>
<div class="solicitud-meta"><span><i class="fa-regular fa-user" aria-hidden="true"></i> <?= biblioEscape($s['nombre']) ?></span><span><?= (int)$s['cantidad'] ?> ejemplar(es)</span><span><?= (int)$s['dias_prestamo'] ?> días de préstamo</span></div>
<details <?= isset($_GET['id'])?'open':'' ?>><summary>Ver detalles y seguimiento</summary><dl class="solicitud-fechas"><div><dt>Solicitada</dt><dd><?= biblioFecha($s['creada']) ?></dd></div><div><dt>Revisada</dt><dd><?= biblioFecha($s['revisada']) ?></dd></div><div><dt>Límite de recogida</dt><dd><?= biblioFecha($s['recoger_antes']) ?></dd></div></dl>
<?php if ($s['motivo']): ?><p class="solicitud-motivo"><strong>Observación:</strong> <?= biblioEscape($s['motivo']) ?></p><?php endif; ?>
<?php if ($gestor && $s['estado']==='pendiente'): ?><form method="post"><?= biblioToken() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><label>Motivo (obligatorio para rechazar)<textarea name="motivo" maxlength="1000" placeholder="Escribe el motivo si vas a rechazar la solicitud."></textarea></label><div class="solicitud-botones"><button class="solicitudes-primary" name="accion" value="aprobar">Aprobar y reservar</button><button class="solicitudes-rechazar" name="accion" value="rechazar">Rechazar</button></div></form><?php endif; ?>
<?php if ($gestor && $s['estado']==='aprobada'): ?><form method="post"><?= biblioToken() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><p>Confirma solo cuando entregues físicamente el libro.</p><button class="solicitudes-primary" name="accion" value="entregar">Confirmar entrega</button></form><?php endif; ?>
</details></article><?php endforeach; ?>
<?php if (!$filas): ?><div class="solicitudes-empty"><span><i class="fa-regular fa-folder-open" aria-hidden="true"></i></span><h3><?= $estado==='pendiente'?'No hay solicitudes pendientes':'No hay solicitudes para este filtro' ?></h3><p><?= $gestor?'Cuando un lector solicite un libro, aparecerá aquí para que puedas revisarlo.':'Aquí podrás consultar el avance de tus solicitudes de libros.' ?></p><?php if ($estado!==''): ?><a href="solicitudes.php?estado=">Ver todas las solicitudes</a><?php endif; ?></div><?php endif; ?>
<div class="solicitudes-listado-footer"><span><?= $total ?> solicitud<?= $total===1?'':'es' ?> · Página <?= $pagina ?></span><nav aria-label="Paginación de solicitudes"><?php if ($pagina>1): ?><a href="?<?= biblioEscape(http_build_query(array_merge($_GET,['pagina'=>$pagina-1]))) ?>">Anterior</a><?php endif; ?><?php if ($offset+30<$total): ?><a href="?<?= biblioEscape(http_build_query(array_merge($_GET,['pagina'=>$pagina+1]))) ?>">Siguiente</a><?php endif; ?></nav></div>
</section></div>
<?php biblioPie(); ?>