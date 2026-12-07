<?php
require __DIR__ . '/../includes/init.php';
requiere_rol(R_DOC);
$doc = doc_actual(); $idd = (int)$doc['id_docente'];
$anio = anio_sel();
$grupos = filas("SELECT g.id_grupo, g.codigo_grupo, cu.codigo, cu.nombre, pa.nombre AS periodo, pa.estado AS estado_periodo FROM grupo_curso g JOIN curso cu ON cu.id_curso=g.id_curso JOIN periodo_academico pa ON pa.id_periodo=g.id_periodo WHERE g.id_docente=? AND YEAR(pa.fecha_inicio)=? ORDER BY pa.fecha_inicio DESC, cu.codigo", [$idd, $anio]);
$idg = (int)($_GET['grupo'] ?? ($grupos[0]['id_grupo'] ?? 0));
$g = null; foreach ($grupos as $x) if ((int)$x['id_grupo'] === $idg) $g = $x;
if (!$g && $grupos) { $g = $grupos[0]; $idg = (int)$g['id_grupo']; }
$fecha = (string)($_GET['fecha'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) $fecha = date('Y-m-d');
$ESTADOS = ['Presente', 'Tardanza', 'Ausente'];
$editable = $g && $g['estado_periodo'] === 'Abierto';
$ins = $g ? filas("SELECT d.id_detalle, e.codigo_estudiante, u.nombres, u.apellidos, a.estado_asistencia FROM detalle_matricula d JOIN matricula m ON m.id_matricula=d.id_matricula JOIN estudiante e ON e.id_estudiante=m.id_estudiante JOIN usuario u ON u.id_usuario=e.id_usuario LEFT JOIN asistencia a ON a.id_detalle=d.id_detalle AND a.fecha_sesion=? WHERE d.id_grupo=? AND d.estado='Inscrito' ORDER BY u.apellidos, u.nombres", [$fecha, $idg]) : [];

if (es_post() && $g) {
    verificar_csrf();
    $accion = (string)($_POST['accion'] ?? '');
    if ($accion === 'asistencia' && $editable) {
        $f = trim((string)($_POST['fecha'] ?? $fecha));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
            flash('error', 'Fecha de sesión no válida.');
            redirigir('docente/asistencia.php?grupo=' . $idg . '&fecha=' . urlencode($fecha));
        }
        $aPost = is_array($_POST['a'] ?? null) ? $_POST['a'] : [];
        $pdo = db(); $pdo->beginTransaction();
        try {
            $n = 0;
            foreach ($ins as $r) {
                $detId = (int)$r['id_detalle'];
                $est = $aPost[$detId] ?? '';
                if (!is_string($est) || !in_array($est, $ESTADOS, true)) continue;
                q('INSERT INTO asistencia (id_detalle, fecha_sesion, estado_asistencia) VALUES (?,?,?) ON DUPLICATE KEY UPDATE estado_asistencia=VALUES(estado_asistencia)', [$detId, $f, $est]);
                $n++;
            }
            auditar('ASISTENCIA', 'grupo_curso', $idg);
            $pdo->commit();
            flash('ok', 'Asistencia del ' . fecha($f) . ' guardada (' . $n . ' estudiantes).');
        } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
        redirigir('docente/asistencia.php?grupo=' . $idg . '&fecha=' . urlencode($f));
    } elseif ($accion === 'anuncio' && $editable) {
        $t = trim((string)($_POST['titulo'] ?? '')); $c = trim((string)($_POST['contenido'] ?? ''));
        if ($t === '' || mb_strlen($t) > 150 || $c === '' || mb_strlen($c) > 2000) {
            flash('error', 'El título (máx. 150 caracteres) y el mensaje (máx. 2000 caracteres) son obligatorios.');
        } else {
            $pdo = db(); $pdo->beginTransaction();
            try {
                q('INSERT INTO anuncio (id_grupo, titulo, contenido, fecha_publicacion) VALUES (?,?,?,NOW())', [$idg, $t, $c]);
                $ida = id_insertado();
                auditar('ANUNCIO', 'anuncio', $ida);
                foreach (filas("SELECT DISTINCT e.id_usuario FROM detalle_matricula d JOIN matricula m ON m.id_matricula=d.id_matricula JOIN estudiante e ON e.id_estudiante=m.id_estudiante WHERE d.id_grupo=? AND d.estado='Inscrito'", [$idg]) as $s)
                    notificar((int)$s['id_usuario'], 'Nuevo anuncio: ' . mb_substr($t, 0, 80), $g['nombre'] . ': ' . mb_substr($c, 0, 200));
                $pdo->commit();
                flash('ok', 'Anuncio publicado y notificado al grupo.');
            } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
        }
        redirigir('docente/asistencia.php?grupo=' . $idg);
    } elseif ($accion === 'borrar_anuncio') {
        $ida = (int)($_POST['id_anuncio'] ?? 0);
        if ($ida > 0) {
            $pdo = db(); $pdo->beginTransaction();
            try {
                $del = q('DELETE FROM anuncio WHERE id_anuncio=? AND id_grupo=?', [$ida, $idg]);
                if ($del->rowCount() > 0) auditar('ANUNCIO_ELIMINADO', 'anuncio', $ida);
                $pdo->commit();
                flash('ok', 'Anuncio retirado.');
            } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
        }
        redirigir('docente/asistencia.php?grupo=' . $idg);
    }
}
$anuncios = $g ? filas('SELECT * FROM anuncio WHERE id_grupo=? ORDER BY fecha_publicacion DESC', [$idg]) : [];
cabecera('Asistencia y anuncios', 'Año ' . $anio . ' · Registre la asistencia de cada sesión y publique anuncios para su grupo');
selector_anio($anio);
?>
<div class="card"><form method="get" class="fila"><div><label>Grupo</label><select name="grupo" onchange="this.form.submit()">
<?php foreach ($grupos as $x): ?><option value="<?= (int)$x['id_grupo'] ?>" <?= (int)$x['id_grupo'] === $idg ? 'selected' : '' ?>><?= e($x['periodo'] . ' · ' . $x['codigo'] . ' ' . $x['nombre'] . ' (' . $x['codigo_grupo'] . ')') ?></option><?php endforeach; ?></select></div>
<div><label>Fecha de la sesión</label><input type="date" name="fecha" value="<?= e($fecha) ?>" onchange="this.form.submit()"></div></form></div>
<?php if (!$g): ?><div class="aviso info">No tiene grupos asignados en <?= $anio ?>.</div><?php else: ?>
<div class="grid2">
<form method="post" class="card"><?= campo_csrf() ?><input type="hidden" name="accion" value="asistencia"><input type="hidden" name="fecha" value="<?= e($fecha) ?>">
 <h2>Asistencia del <?= fecha($fecha) ?></h2><div class="tabla"><table><tr><th>Código</th><th>Estudiante</th><?php foreach ($ESTADOS as $s): ?><th><?= e($s) ?></th><?php endforeach; ?></tr>
 <?php foreach ($ins as $r): ?><tr><td><?= e($r['codigo_estudiante']) ?></td><td><?= e($r['apellidos'] . ', ' . $r['nombres']) ?></td>
 <?php foreach ($ESTADOS as $s): ?><td><input type="radio" name="a[<?= (int)$r['id_detalle'] ?>]" value="<?= e($s) ?>" <?= $r['estado_asistencia'] === $s ? 'checked' : '' ?> <?= $editable ? '' : 'disabled' ?>></td><?php endforeach; ?></tr><?php endforeach; ?>
 <?php if (!$ins): ?><tr><td colspan="5" class="muted">Sin estudiantes inscritos.</td></tr><?php endif; ?></table></div>
 <?php if ($editable && $ins): ?><p><button class="btn" type="submit">Guardar asistencia</button></p><?php endif; ?></form>
<div>
 <form method="post" class="card"><?= campo_csrf() ?><input type="hidden" name="accion" value="anuncio"><h2>Nuevo anuncio</h2>
  <label>Título</label><input type="text" name="titulo" maxlength="150"><label>Mensaje</label><textarea name="contenido" maxlength="2000"></textarea>
  <p><button class="btn" type="submit" <?= $editable ? '' : 'disabled' ?>>Publicar anuncio</button></p></form>
 <div class="card"><h2>Anuncios publicados</h2><ul class="lista">
 <?php foreach ($anuncios as $a): ?><li><b><?= e($a['titulo']) ?></b> <span class="muted">· <?= fecha_hora($a['fecha_publicacion']) ?></span><br><?= e($a['contenido']) ?>
  <form class="inline" method="post" onsubmit="return confirm('¿Retirar este anuncio?')"><?= campo_csrf() ?><input type="hidden" name="accion" value="borrar_anuncio"><input type="hidden" name="id_anuncio" value="<?= (int)$a['id_anuncio'] ?>"><button class="btn peq rojo">Retirar</button></form></li><?php endforeach; ?>
 <?php if (!$anuncios): ?><li class="muted">Aún no hay anuncios.</li><?php endif; ?></ul></div>
</div></div>
<?php endif; pie();
