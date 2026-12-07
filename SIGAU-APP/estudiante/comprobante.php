<?php
require __DIR__ . '/../includes/init.php';
requiere_rol(R_EST);
$est = est_actual();
$idm = (int)($_GET['m'] ?? 0);
if ($idm <= 0) { http_response_code(404); exit('Matrícula no encontrada.'); }
$m = fila("SELECT m.*, pa.nombre AS periodo FROM matricula m JOIN periodo_academico pa ON pa.id_periodo=m.id_periodo WHERE m.id_matricula=? AND m.id_estudiante=?", [$idm, (int)$est['id_estudiante']]);
if (!$m) { http_response_code(404); exit('Matrícula no encontrada.'); }
$det = filas("SELECT cu.codigo, cu.nombre, cu.creditos, g.codigo_grupo, CONCAT(u.nombres,' ',u.apellidos) AS docente, (SELECT GROUP_CONCAT(CONCAT(h.dia_semana,' ',TIME_FORMAT(h.hora_inicio,'%H:%i'),'-',TIME_FORMAT(h.hora_fin,'%H:%i')) SEPARATOR ', ') FROM horario h WHERE h.id_grupo=g.id_grupo) AS horario FROM detalle_matricula d JOIN grupo_curso g ON g.id_grupo=d.id_grupo JOIN curso cu ON cu.id_curso=g.id_curso LEFT JOIN docente dd ON dd.id_docente=g.id_docente LEFT JOIN usuario u ON u.id_usuario=dd.id_usuario WHERE d.id_matricula=? AND d.estado='Inscrito' ORDER BY cu.codigo", [$m['id_matricula']]);
$o = fila('SELECT * FROM orden_pago WHERE id_matricula=? LIMIT 1', [$m['id_matricula']]);
$num = 'MAT-' . date('Y', strtotime($m['fecha_matricula'])) . '-' . str_pad((string)$m['id_matricula'], 6, '0', STR_PAD_LEFT);
cabecera('Comprobante de matrícula', $num);
?>
<p class="no-print"><button class="btn" onclick="window.print()">Descargar / imprimir comprobante</button> <a class="btn sec" href="matricula.php">Volver</a></p>
<div class="doc-descargable doc-tema-matricula">
 <div class="doc-print-header">
  <div>
   <span class="doc-tema-badge">Comprobante de matrícula</span>
   <div class="doc-print-brand">SIGAU · Universidad en Línea</div>
  </div>
  <div class="doc-print-meta">
   <b>Referencia:</b> <?= e($num) ?><br>
   <b>Emitido:</b> <?= fecha_hora($m['fecha_matricula']) ?>
  </div>
 </div>
 <h2 style="margin:0 0 10px;color:#0f766e;">COMPROBANTE DE MATRÍCULA</h2>
 <p style="margin:0 0 14px;line-height:1.6;">
  <b>N.º de matrícula:</b> <?= e($num) ?><br>
  <b>Estudiante:</b> <?= e(usuario()['nombres'] . ' ' . usuario()['apellidos']) ?> (<?= e($est['codigo_estudiante']) ?>)<br>
  <b>Carrera:</b> <?= e($est['carrera']) ?><br>
  <b>Período:</b> <?= e($m['periodo']) ?><br>
  <b>Fecha de emisión:</b> <?= fecha_hora($m['fecha_matricula']) ?>
 </p>
 <table>
  <tr><th>Código</th><th>Asignatura</th><th>Grupo</th><th>Docente</th><th>Horario</th><th class="num">Cr.</th></tr>
  <?php foreach ($det as $d): ?>
  <tr><td><?= e($d['codigo']) ?></td><td><?= e($d['nombre']) ?></td><td><?= e($d['codigo_grupo']) ?></td><td><?= e($d['docente']) ?></td><td><?= e($d['horario']) ?></td><td class="num"><?= (int)$d['creditos'] ?></td></tr>
  <?php endforeach; ?>
 </table>
 <p style="margin:12px 0 0;"><b>Total de créditos:</b> <?= (int)$m['total_creditos'] ?><?php if ($o): ?> · <b>Orden de pago:</b> <?= money($o['monto']) ?> <?= chip_estado($o['estado']) ?><?php endif; ?></p>
</div>
<?php pie();
