<?php
$tipos=[
 'nueva'=>['Nueva solicitud','book-open','azul'],
 'pendiente'=>['Solicitud en revisión','clock','ambar'],
 'aprobada'=>['Tu libro está listo para recoger','check','verde'],
 'rechazada'=>['Solicitud no aprobada','circle-xmark','rojo'],
 'entregada'=>['Entrega registrada','book','azul'],
 'vencida'=>['Plazo de recogida vencido','calendar-xmark','gris']
];
?>
<link rel="stylesheet" href="assets/notificaciones.css?v=20261022">
<div class="avisos-vista">
<section class="avisos-cabecera"><div><span class="avisos-eyebrow">TU BUZÓN</span><h1>Notificaciones</h1><p>Avisos y novedades de la biblioteca, en un solo lugar.</p></div><span class="avisos-contador"><i class="fa-regular fa-bell" aria-hidden="true"></i> <?= $sinLeer ?> sin leer</span></section>
<div class="avisos-barra"><p>Más recientes primero · Hora de Bogotá</p><a href="solicitudes.php">Ver solicitudes <span aria-hidden="true">→</span></a></div>
<section class="avisos-lista" aria-label="Avisos de la biblioteca">
<?php foreach (array_slice($avisos,0,30) as $a):
[$tituloAviso,$iconoAviso,$colorAviso]=$tipos[$a['evento']]??['Actualización de solicitud','bell','azul']; ?>
<article class="aviso-tarjeta <?= $a['leida']?'aviso-leido':'aviso-nuevo' ?>">
<div class="aviso-icono aviso-<?= $colorAviso ?>"><i class="fa-solid fa-<?= $iconoAviso ?>" aria-hidden="true"></i></div>
<div class="aviso-cuerpo"><div class="aviso-titulo"><h2><?= biblioEscape($tituloAviso) ?></h2><span class="aviso-estado"><?= $a['leida']?'Leída':'Sin leer' ?></span></div>
<p class="aviso-fecha"><?= biblioFecha($a['creada']) ?></p><p class="aviso-mensaje"><?= biblioEscape($a['mensaje']) ?></p>
<div class="aviso-acciones"><a href="solicitudes.php?estado=&amp;id=<?= (int)$a['solicitud_id'] ?>">Ver solicitud <span aria-hidden="true">→</span></a>
<?php if (!$a['leida']): ?><form method="post"><?= biblioToken() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button type="submit"><i class="fa-solid fa-check" aria-hidden="true"></i> Marcar como leída</button></form><?php endif; ?></div></div>
</article>
<?php endforeach; ?>
<?php if (!$avisos): ?><div class="avisos-vacio"><i class="fa-regular fa-bell" aria-hidden="true"></i><h2><?= $pagina>1?'No hay más avisos':'Todavía no tienes notificaciones' ?></h2><p>Aquí verás las novedades cuando se registre o cambie una solicitud.</p><a href="solicitudes.php">Consultar solicitudes →</a></div><?php endif; ?>
</section>
<?php if ($pagina>1 || $mas): ?><nav class="avisos-paginacion" aria-label="Páginas de notificaciones"><?php if ($pagina>1): ?><a href="?pagina=<?= $pagina-1 ?>">← Anterior</a><?php endif; ?><span>Página <?= $pagina ?></span><?php if ($mas): ?><a href="?pagina=<?= $pagina+1 ?>">Siguiente →</a><?php endif; ?></nav><?php endif; ?>
</div>
