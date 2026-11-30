<?php
// La consulta principal limita los resultados al lector autenticado.
$etiquetas=['pendiente'=>'En revisión','aprobada'=>'Lista para recoger','rechazada'=>'No aprobada','entregada'=>'Libro entregado','vencida'=>'Plazo vencido'];
$iconos=['pendiente'=>'clock','aprobada'=>'check','rechazada'=>'circle-xmark','entregada'=>'book-open','vencida'=>'calendar-xmark'];
biblioCabecera('Mis solicitudes', false);
?>
<link rel="stylesheet" href="assets/solicitudes-lector.css?v=20261018">
<div class="lector-solicitudes">
<section class="historial-cabecera">
<div><span class="lector-eyebrow">MI BIBLIOTECA</span><h1>Mis solicitudes</h1><p>Consulta la respuesta de la biblioteca y cuándo recoger tus libros.</p></div>
<a class="historial-catalogo" href="libros_disponibles.php"><i class="fa-solid fa-plus" aria-hidden="true"></i> Solicitar un libro</a>
</section>
<aside class="lector-guia" aria-label="Cómo funciona una solicitud"><i class="fa-regular fa-lightbulb" aria-hidden="true"></i><p><strong>Solicita, espera la aprobación y recoge tu libro.</strong><br>Cuando esté aprobado, tendrás 24 horas para recogerlo. El préstamo comienza al recibirlo.</p></aside>
<nav class="historial-filtros" aria-label="Filtrar mis solicitudes">
<?php foreach ([''=>'Todas']+$etiquetas as $valor=>$texto): ?><a href="?<?= biblioEscape(http_build_query(['estado'=>$valor])) ?>" <?= $estado===$valor?'class="selected" aria-current="page"':'' ?>><?= biblioEscape($texto) ?></a><?php endforeach; ?>
</nav>
<div class="historial-resumen"><h2><?= $estado===''?'Tu historial':biblioEscape($etiquetas[$estado]??'Tu historial') ?> <span><?= (int)$total ?></span></h2><a href="prestamos_usuario.php">Mis préstamos y devoluciones <span aria-hidden="true">→</span></a></div>
<section class="historial-lista" aria-label="Mis solicitudes">
<?php foreach ($filas as $s): ?>
<article class="historial-libro lector-<?= biblioEscape($s['estado']) ?>" id="solicitud-<?= (int)$s['id'] ?>">
<div class="historial-libro-icon"><i class="fa-solid fa-book" aria-hidden="true"></i></div>
<div class="historial-libro-info">
<div class="lector-titulo"><h3><?= biblioEscape($s['titulo']) ?></h3><span class="solicitud-estado estado-<?= biblioEscape($s['estado']) ?>"><i class="fa-solid fa-<?= $iconos[$s['estado']]??'book' ?>" aria-hidden="true"></i> <?= biblioEscape($etiquetas[$s['estado']]??$s['estado']) ?></span></div>
<p class="historial-fecha">Solicitud #<?= (int)$s['id'] ?> · <?= (int)$s['cantidad'] ?> ejemplar<?= (int)$s['cantidad']===1?'':'es' ?> · <?= (int)$s['dias_prestamo'] ?> días de préstamo</p>
<div class="lector-siguiente">
<?php if ($s['estado']==='pendiente'): ?><strong>La biblioteca está revisando tu solicitud</strong><p>Te avisaremos en la campanita cuando haya una respuesta. Aún no necesitas acercarte a recogerlo.</p>
<?php elseif ($s['estado']==='aprobada'): ?><strong>¡Tu libro te espera en la biblioteca!</strong><p>Recógelo antes del <b><?= biblioFecha($s['recoger_antes']) ?></b> (hora de Bogotá). Si no lo recoges a tiempo, la reserva se libera.</p>
<?php elseif ($s['estado']==='rechazada'): ?><strong>Esta solicitud no fue aprobada</strong><p><?= biblioEscape($s['motivo']?:'Acércate a la biblioteca para conocer el motivo.') ?></p><a href="libros_disponibles.php">Buscar otro libro <span aria-hidden="true">→</span></a>
<?php elseif ($s['estado']==='entregada'): ?><strong>La entrega de este libro ya fue registrada</strong><p>Consulta la fecha de devolución y el estado actual en Mis préstamos.</p><a href="prestamos_usuario.php">Ver mis préstamos <span aria-hidden="true">→</span></a>
<?php elseif ($s['estado']==='vencida'): ?><strong>Terminó el plazo para recoger este libro</strong><p>La reserva se liberó. Puedes solicitarlo de nuevo si hay ejemplares disponibles.</p><a href="libros_disponibles.php">Consultar disponibilidad <span aria-hidden="true">→</span></a><?php endif; ?>
</div>
<details class="lector-detalles"><summary>Ver fechas de la solicitud</summary><dl><div><dt>Solicitada</dt><dd><?= biblioFecha($s['creada']) ?></dd></div><?php if ($s['revisada']): ?><div><dt>Revisada</dt><dd><?= biblioFecha($s['revisada']) ?></dd></div><?php endif; ?></dl><small>Hora de Bogotá</small></details>
</div></article>
<?php endforeach; ?>
<?php if (!$filas): ?><div class="historial-vacio"><i class="fa-solid fa-book-open" aria-hidden="true"></i><h3><?= $estado===''?'Tu próxima lectura empieza aquí':'No hay solicitudes en este estado' ?></h3><p><?= $estado===''?'Explora los libros disponibles y envía tu primera solicitud.':'Elige otro filtro o consulta todo tu historial.' ?></p><a href="<?= $estado===''?'libros_disponibles.php':'solicitudes.php' ?>"><?= $estado===''?'Explorar catálogo':'Ver todas mis solicitudes' ?></a></div><?php endif; ?>
</section>
<?php if ($pagina>1 || $offset+30<$total): ?><nav class="historial-paginacion" aria-label="Páginas de mis solicitudes"><?php if ($pagina>1): ?><a href="?<?= biblioEscape(http_build_query(['estado'=>$estado,'pagina'=>$pagina-1])) ?>">Anterior</a><?php endif; ?><span>Página <?= (int)$pagina ?></span><?php if ($offset+30<$total): ?><a href="?<?= biblioEscape(http_build_query(['estado'=>$estado,'pagina'=>$pagina+1])) ?>">Siguiente</a><?php endif; ?></nav><?php endif; ?>
</div>
<?php biblioPie(); ?>
