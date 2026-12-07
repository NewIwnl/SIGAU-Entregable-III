<?php
require __DIR__ . '/../includes/init.php';
requiere_rol(R_EST);
$est = est_actual(); $ide = (int)$est['id_estudiante'];
marcar_vencidas();
$anio = anio_sel();
$METODOS = ['Tarjeta de crédito / débito', 'Yappy', 'Transferencia / ACH'];
if (es_post()) {
    verificar_csrf();
    $ido = (int)($_POST['id_orden'] ?? 0);
    $rawMonto = trim((string)($_POST['monto'] ?? ''));
    $metodo = $_POST['metodo'] ?? '';
    if (!preg_match('/^\d+(?:[.,]\d{1,2})?$/', $rawMonto)) {
        flash('error', 'Ingrese un monto numérico válido con hasta dos decimales.');
    } else {
        $monto = round((float)str_replace(',', '.', $rawMonto), 2);
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $o = fila("SELECT o.*, o.monto - COALESCE((SELECT SUM(p.monto) FROM pago p WHERE p.id_orden=o.id_orden AND p.estado_conciliacion IN ('Conciliado','En proceso')),0) AS saldo FROM orden_pago o WHERE o.id_orden=? AND o.id_estudiante=? AND o.estado<>'Cancelada' FOR UPDATE", [$ido, $ide]);
            if (!$o) {
                $pdo->rollBack();
                flash('error', 'Orden de pago no válida.');
            } elseif (!in_array($metodo, $METODOS, true)) {
                $pdo->rollBack();
                flash('error', 'Seleccione un método de pago.');
            } elseif (!is_finite($monto) || $monto <= 0 || $monto > (float)$o['saldo'] + 0.001) {
                $pdo->rollBack();
                flash('error', 'El monto debe ser mayor que 0 y no superar el saldo de la orden (' . money($o['saldo']) . ').');
            } else {
                $ref = 'PG-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
                q("INSERT INTO pago (id_orden, referencia_pasarela, metodo_pago, monto, fecha_pago, estado_conciliacion) VALUES (?,?,?,?,NOW(),'En proceso')", [$ido, $ref, $metodo, $monto]);
                auditar('PAGO', 'pago', id_insertado());
                notificar(usuario()['id'], 'Pago recibido', 'Su pago ' . $ref . ' por ' . money($monto) . ' está en proceso de conciliación.');
                $pdo->commit();
                flash('ok', 'Pago registrado (' . $ref . '). Quedará conciliado cuando el área financiera lo verifique. Pasarela en modo de demostración: no se realiza ningún cobro real.');
            }
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $ex;
        }
    }
    redirigir('estudiante/pagos.php');
}
$ordenes = filas("SELECT o.*, COALESCE((SELECT SUM(p.monto) FROM pago p WHERE p.id_orden=o.id_orden AND p.estado_conciliacion IN ('Conciliado','En proceso')),0) AS pagado FROM orden_pago o WHERE o.id_estudiante=? AND YEAR(o.fecha_emision)=? ORDER BY o.fecha_emision DESC, o.id_orden DESC", [$ide, $anio]);
$fact = 0; foreach ($ordenes as $o) if ($o['estado'] !== 'Cancelada') $fact += (float)$o['monto'];
$saldo = saldo_estudiante($ide, $anio);
$recibos = filas("SELECT r.numero_recibo, r.fecha_emision, p.monto, p.metodo_pago, o.concepto FROM recibo r JOIN pago p ON p.id_pago=r.id_pago JOIN orden_pago o ON o.id_orden=p.id_orden WHERE o.id_estudiante=? AND YEAR(o.fecha_emision)=? ORDER BY r.fecha_emision DESC", [$ide, $anio]);
cabecera('Pagos y estado de cuenta', 'Órdenes de pago, abonos y recibos · Año ' . $anio);
selector_anio($anio);
?>
<div class="kpis">
 <div class="kpi"><b><?= money($fact) ?></b><span>Total facturado en <?= $anio ?></span></div>
 <div class="kpi"><b class="verde"><?= money($fact - $saldo) ?></b><span>Total pagado</span></div>
 <div class="kpi"><b class="<?= $saldo > 0 ? 'rojo' : 'verde' ?>"><?= money($saldo) ?></b><span>Saldo pendiente</span></div>
</div>
<div class="card"><h2>Órdenes de pago</h2><div class="tabla"><table>
<tr><th>Concepto</th><th>Emisión</th><th>Vence</th><th class="num">Monto</th><th class="num">Pagado</th><th>Estado</th><th>Pagar</th></tr>
<?php foreach ($ordenes as $o): $sal = max(0, (float)$o['monto'] - (float)$o['pagado']); ?>
<tr><td><?= e($o['concepto']) ?></td><td><?= fecha($o['fecha_emision']) ?></td><td><?= fecha($o['fecha_vencimiento']) ?></td><td class="num"><?= money($o['monto']) ?></td><td class="num"><?= money($o['pagado']) ?></td><td><?= chip_estado($o['estado']) ?></td>
<td><?php if ($o['estado'] !== 'Cancelada' && $sal > 0.001): ?>
 <form class="inline" method="post"><?= campo_csrf() ?><input type="hidden" name="id_orden" value="<?= (int)$o['id_orden'] ?>">
 <input type="number" name="monto" step="0.01" min="0.01" max="<?= number_format($sal, 2, '.', '') ?>" value="<?= number_format($sal, 2, '.', '') ?>" style="width:100px">
 <select name="metodo"><?php foreach ($METODOS as $m): ?><option><?= e($m) ?></option><?php endforeach; ?></select>
 <button class="btn peq">Pagar</button></form><?php else: ?>—<?php endif; ?></td></tr>
<?php endforeach; if (!$ordenes): ?><tr><td colspan="7" class="muted">No tiene órdenes de pago en <?= $anio ?>.</td></tr><?php endif; ?>
</table></div><p class="muted">Pasarela de pago en modo de demostración: el pago queda «En proceso» hasta que el administrador financiero lo concilie y se emita el recibo.</p></div>
<div class="card"><h2>Recibos</h2><div class="tabla"><table><tr><th>N.º recibo</th><th>Fecha</th><th>Concepto</th><th>Método</th><th class="num">Monto</th></tr>
<?php foreach ($recibos as $r): ?><tr><td><?= e($r['numero_recibo']) ?></td><td><?= fecha_hora($r['fecha_emision']) ?></td><td><?= e($r['concepto']) ?></td><td><?= e($r['metodo_pago']) ?></td><td class="num"><?= money($r['monto']) ?></td></tr><?php endforeach; ?>
<?php if (!$recibos): ?><tr><td colspan="5" class="muted">Todavía no hay recibos emitidos.</td></tr><?php endif; ?></table></div></div>
<?php pie();
