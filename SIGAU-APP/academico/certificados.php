<?php
require __DIR__ . '/../includes/init.php';
requiere_rol(R_ACA);
$ESTADOS_C = ['Solicitado','Emitido','Rechazado'];
if (es_post()) {
    verificar_csrf();
    $id = (int)($_POST['id'] ?? 0); $acc = (string)($_POST['accion'] ?? '');
    $pdo = db(); $pdo->beginTransaction();
    try {
        $c = fila("SELECT c.*, e.id_usuario FROM certificado c JOIN estudiante e ON e.id_estudiante=c.id_estudiante WHERE c.id_certificado=? AND c.estado='Solicitado' FOR UPDATE", [$id]);
        if (!$c) {
            $pdo->rollBack();
            flash('error', 'La solicitud no existe o ya fue atendida.');
        } elseif ($acc === 'emitir') {
            q("UPDATE certificado SET estado='Emitido', fecha_emision=NOW() WHERE id_certificado=?", [$id]);
            auditar('EMITIR_CERTIFICADO', 'certificado', $id);
            notificar((int)$c['id_usuario'], 'Certificado emitido', 'Su ' . mb_strtolower($c['tipo']) . ' ya está disponible (código ' . $c['codigo_verificacion'] . ').');
            $pdo->commit();
            flash('ok', 'Documento emitido.');
        } elseif ($acc === 'rechazar') {
            q("UPDATE certificado SET estado='Rechazado' WHERE id_certificado=?", [$id]);
            auditar('RECHAZAR_CERTIFICADO', 'certificado', $id);
            notificar((int)$c['id_usuario'], 'Solicitud rechazada', 'Su solicitud de ' . mb_strtolower($c['tipo']) . ' fue rechazada. Comuníquese con la secretaría académica.');
            $pdo->commit();
            flash('ok', 'Solicitud rechazada.');
        } else {
            $pdo->rollBack();
        }
    } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
    redirigir('academico/certificados.php');
}
$f = (string)($_GET['estado'] ?? '');
if (!in_array($f, $ESTADOS_C, true)) $f = '';
$rows = filas("SELECT c.*, e.codigo_estudiante, u.nombres, u.apellidos FROM certificado c JOIN estudiante e ON e.id_estudiante=c.id_estudiante JOIN usuario u ON u.id_usuario=e.id_usuario" . ($f ? ' WHERE c.estado=?' : '') . " ORDER BY FIELD(c.estado,'Solicitado','Emitido','Rechazado'), c.fecha_solicitud DESC", $f ? [$f] : []);
cabecera('Certificados', 'Solicitudes de constancias y certificados de los estudiantes');
?>
<div class="card"><div class="acciones" style="margin-bottom:12px"><a class="btn peq <?= $f ? 'sec' : '' ?>" href="?">Todos</a><?php foreach ($ESTADOS_C as $s): ?><a class="btn peq <?= $f === $s ? '' : 'sec' ?>" href="?estado=<?= urlencode($s) ?>"><?= e($s) ?></a><?php endforeach; ?></div>
<div class="tabla"><table><tr><th>Código de verificación</th><th>Estudiante</th><th>Documento</th><th>Finalidad</th><th>Solicitado</th><th>Estado</th><th></th></tr>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['codigo_verificacion']) ?></td><td><?= e($r['codigo_estudiante'] . ' · ' . $r['nombres'] . ' ' . $r['apellidos']) ?></td><td><?= e($r['tipo']) ?></td><td><?= e($r['motivo']) ?></td><td><?= fecha($r['fecha_solicitud']) ?></td><td><?= chip_estado($r['estado']) ?></td>
<td class="acciones"><?php if ($r['estado'] === 'Solicitado'): ?>
 <form class="inline" method="post"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= (int)$r['id_certificado'] ?>"><button class="btn peq" name="accion" value="emitir">Emitir</button><button class="btn peq rojo" name="accion" value="rechazar">Rechazar</button></form>
 <?php elseif ($r['estado'] === 'Emitido'): ?><a class="btn peq sec" href="<?= url('certificado.php?codigo=' . urlencode($r['codigo_verificacion'])) ?>">Ver</a><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="7" class="muted">No hay solicitudes.</td></tr><?php endif; ?></table></div></div>
<?php pie();
