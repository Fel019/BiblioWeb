<?php if (isset($_SESSION['id'])):
$avisosTotal = 0;
if (isset($conn)) {
    $avisosConsulta = $conn->prepare('SELECT COUNT(*) FROM notificaciones WHERE usuario_id=? AND leida IS NULL');
    $avisosConsulta->execute([(int) $_SESSION['id']]);
    $avisosTotal = (int) $avisosConsulta->fetchColumn();
}
?>
<style>
.biblio-campana{position:relative;display:inline-flex!important;align-items:center;justify-content:center;width:44px;min-width:44px;height:44px;padding:10px!important;border:1px solid #dce5ef;border-radius:50%;background:#fff;color:#264965!important;text-decoration:none;box-sizing:border-box}.biblio-campana svg{width:23px;height:23px}.biblio-campana:focus-visible{outline:3px solid #168371;outline-offset:3px}.biblio-campana .biblio-badge{position:absolute;top:-4px;right:-5px;background:#c62828;color:#fff;border:2px solid white;border-radius:20px;min-width:21px;padding:1px 5px;font:700 12px/17px system-ui;text-align:center}.biblio-badge[hidden]{display:none}.biblio-campana::before{content:none!important}
</style>
<a class="biblio-campana" href="notificaciones.php" aria-label="Notificaciones: <?= $avisosTotal ?> sin leer" title="<?= $avisosTotal ? $avisosTotal.' notificaciones nuevas' : 'Sin notificaciones nuevas' ?>">
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9Z"/><path d="M10 21h4M12 2V1"/></svg>
<span class="biblio-badge" aria-hidden="true" <?= $avisosTotal ? '' : 'hidden' ?>><?= $avisosTotal > 99 ? '99+' : $avisosTotal ?></span>
</a>
<script>
(()=>{const bell=document.querySelector('.biblio-campana');async function contar(){try{const r=await fetch('notificaciones.php?contador=1',{cache:'no-store'});if(!r.ok)return;const d=await r.json(),n=Number(d.total)||0,b=bell.querySelector('.biblio-badge');b.hidden=n===0;b.textContent=n>99?'99+':n;bell.setAttribute('aria-label',`Notificaciones: ${n} sin leer`);bell.title=n?`${n} notificaciones nuevas`:'Sin notificaciones nuevas';}catch(e){}}setInterval(contar,30000);document.addEventListener('visibilitychange',()=>{if(!document.hidden)contar();});})();
</script>
<?php endif; ?>
