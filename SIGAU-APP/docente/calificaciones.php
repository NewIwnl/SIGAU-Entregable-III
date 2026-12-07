<?php
require __DIR__ . '/../includes/init.php';
requiere_rol(R_DOC);
$doc = doc_actual(); $idd = (int)$doc['id_docente'];
$anio = anio_sel();
$grupos = filas("SELECT g.id_grupo, g.codigo_grupo, cu.codigo, cu.nombre, pa.nombre AS periodo, pa.estado AS estado_periodo FROM grupo_curso g JOIN curso cu ON cu.id_curso=g.id_curso JOIN periodo_academico pa ON pa.id_periodo=g.id_periodo WHERE g.id_docente=? AND YEAR(pa.fecha_inicio)=? ORDER BY pa.fecha_inicio DESC, cu.codigo", [$idd, $anio]);
$idg = (int)($_GET['grupo'] ?? ($grupos[0]['id_grupo'] ?? 0));
$g = null; foreach ($grupos as $x) if ((int)$x['id_grupo'] === $idg) $g = $x;
if (!$g && $grupos) { $g = $grupos[0]; $idg = (int)$g['id_grupo']; }
$TIPOS = ['Parcial 1' => 'p1', 'Parcial 2' => 'p2', 'Final' => 'fin'];
$errores = [];
$ins = $g ? filas("SELECT d.id_detalle, e.codigo_estudiante, u.id_usuario AS uid, u.nombres, u.apellidos, MAX(CASE WHEN c.tipo_evaluacion='Parcial 1' THEN c.nota END) AS p1, MAX(CASE WHEN c.tipo_evaluacion='Parcial 2' THEN c.nota END) AS p2, MAX(CASE WHEN c.tipo_evaluacion='Final' THEN c.nota END) AS fin FROM detalle_matricula d JOIN matricula m ON m.id_matricula=d.id_matricula JOIN estudiante e ON e.id_estudiante=m.id_estudiante JOIN usuario u ON u.id_usuario=e.id_usuario LEFT JOIN calificacion c ON c.id_detalle=d.id_detalle WHERE d.id_grupo=? AND d.estado='Inscrito' GROUP BY d.id_detalle, e.codigo_estudiante, u.id_usuario, u.nombres, u.apellidos ORDER BY u.apellidos, u.nombres", [$idg]) : [];
$editable = $g && $g['estado_periodo'] === 'Abierto';

if (es_post() && $editable) {
    verificar_csrf();
    $post = is_array($_POST['n'] ?? null) ? $_POST['n'] : [];
    $cambios = [];
    foreach ($ins as $r) {
        $detId = (int)$r['id_detalle'];
        foreach ($TIPOS as $tipo => $k) {
            $raw = $post[$detId][$k] ?? '';
            if (!is_scalar($raw)) { $errores[$detId][$k] = 'Valor no válido.'; continue; }
            $v = trim((string)$raw);
            if ($v === '') continue;
            if (!preg_match('/^\d{1,3}(?:[.,]\d{1,2})?$/', $v)) { $errores[$detId][$k] = 'La nota debe estar entre 0 y 100'; continue; }
            $num = (float)str_replace(',', '.', $v);
            if (!is_finite($num) || $num < 0 || $num > 100) { $errores[$detId][$k] = 'La nota debe estar entre 0 y 100'; continue; }
            $red = round($num, 2);
            if ($r[$k] === null || abs((float)$r[$k] - $red) > 0.001) $cambios[] = [$r, $tipo, $red];
        }
    }
    if ($errores) {
        flash('error', 'Corrija las notas marcadas en rojo. No se guardó ningún cambio.');
    } else {
        $pdo = db(); $pdo->beginTransaction();
        try {
            $avisar = [];
            foreach ($cambios as [$r, $tipo, $v]) {
                $detId = (int)$r['id_detalle'];
                $valido = (int)valor("SELECT COUNT(*) FROM detalle_matricula d JOIN grupo_curso g ON g.id_grupo=d.id_grupo JOIN periodo_academico pa ON pa.id_periodo=g.id_periodo WHERE d.id_detalle=? AND d.id_grupo=? AND g.id_docente=? AND d.estado='Inscrito' AND pa.estado='Abierto'", [$detId, $idg, $idd]);
                if ($valido === 0) continue;
                q('INSERT INTO calificacion (id_detalle, tipo_evaluacion, nota, fecha_registro) VALUES (?,?,?,NOW()) ON DUPLICATE KEY UPDATE nota=VALUES(nota), fecha_registro=NOW()', [$detId, $tipo, $v]);
                auditar('REGISTRO_NOTA', 'detalle_matricula', $detId);
                $avisar[(int)$r['uid']] = true;
            }
            foreach (array_keys($avisar) as $uid) notificar($uid, 'Calificación publicada', 'Se publicaron calificaciones de ' . $g['nombre'] . '.');
            $pdo->commit();
        } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
        flash('ok', $cambios ? count($cambios) . ' calificación(es) guardada(s) y notificada(s) a los estudiantes.' : 'No hubo cambios que guardar.');
        redirigir('docente/calificaciones.php?grupo=' . $idg);
    }
}
cabecera('Registro de calificaciones', 'Año ' . $anio . ' · Parcial 1 (30 %), Parcial 2 (30 %) y Final (40 %) · escala de 0 a 100');
selector_anio($anio);
?>
<div class="card"><form method="get" class="fila"><div><label>Grupo</label><select name="grupo" onchange="this.form.submit()">
<?php foreach ($grupos as $x): ?><option value="<?= (int)$x['id_grupo'] ?>" <?= (int)$x['id_grupo'] === $idg ? 'selected' : '' ?>><?= e($x['periodo'] . ' · ' . $x['codigo'] . ' ' . $x['nombre'] . ' (' . $x['codigo_grupo'] . ')') ?></option><?php endforeach; ?>
</select></div><noscript><button class="btn">Ver</button></noscript></form></div>
<?php if (!$g): ?><div class="aviso info">No tiene grupos asignados en <?= $anio ?>.</div><?php else: ?>
<?php if (!$editable): ?><div class="aviso warn">El período de este grupo está cerrado: las calificaciones son de solo lectura.</div><?php endif; ?>
<form method="post"><?= campo_csrf() ?>
<div class="card"><h2><?= e($g['codigo'] . ' · ' . $g['nombre']) ?> — Grupo <?= e($g['codigo_grupo']) ?></h2><div class="tabla"><table>
<tr><th>Código</th><th>Estudiante</th><th>Parcial 1</th><th>Parcial 2</th><th>Final</th><th class="num">Nota final</th></tr>
<?php foreach ($ins as $r):
   $nf = ($r['p1'] !== null && $r['p2'] !== null && $r['fin'] !== null) ? round(0.3 * $r['p1'] + 0.3 * $r['p2'] + 0.4 * $r['fin'], 1) : null; ?>
<tr><td><?= e($r['codigo_estudiante']) ?></td><td><?= e($r['apellidos'] . ', ' . $r['nombres']) ?></td>
<?php foreach ($TIPOS as $tipo => $k): $err = $errores[$r['id_detalle']][$k] ?? ''; $val = $errores ? ($_POST['n'][$r['id_detalle']][$k] ?? '') : ($r[$k] === null ? '' : nota($r[$k])); ?>
 <td style="min-width:110px"><input type="text" inputmode="decimal" name="n[<?= (int)$r['id_detalle'] ?>][<?= $k ?>]" value="<?= e($val) ?>" class="<?= $err ? 'error' : '' ?>" <?= $editable ? '' : 'readonly' ?> style="width:90px"><?php if ($err): ?><div class="err"><?= e($err) ?></div><?php endif; ?></td>
<?php endforeach; ?>
 <td class="num"><?= $nf === null ? chip_estado('En curso') : '<b>' . nota($nf) . '</b> ' . chip_estado($nf >= NOTA_APROBACION ? 'Aprobada' : 'Reprobada') ?></td></tr>
<?php endforeach; if (!$ins): ?><tr><td colspan="6" class="muted">No hay estudiantes inscritos en este grupo.</td></tr><?php endif; ?>
</table></div>
<?php if ($editable && $ins): ?><p><button class="btn" type="submit">Guardar calificaciones</button></p><?php endif; ?></div></form>
<?php endif; pie();
