<?php
require __DIR__ . '/includes/init.php';
requiere_rol(R_EST, R_ACA);
$cod = trim((string)($_GET['codigo'] ?? ''));
$c = ($cod !== '' && mb_strlen($cod) <= 64)
    ? fila("SELECT c.*, e.codigo_estudiante, e.fecha_ingreso, e.estado_academico, e.id_estudiante AS ide, e.id_usuario AS uid_est, ca.nombre AS carrera, ca.creditos_totales, u.nombres, u.apellidos, u.cedula
            FROM certificado c JOIN estudiante e ON e.id_estudiante=c.id_estudiante JOIN usuario u ON u.id_usuario=e.id_usuario LEFT JOIN carrera ca ON ca.id_carrera=e.id_carrera
            WHERE c.codigo_verificacion=?", [$cod])
    : null;
if (!$c || $c['estado'] !== 'Emitido') { http_response_code(404); exit('Certificado no disponible.'); }
if ((int)usuario()['rol'] === R_EST && (int)$c['uid_est'] !== (int)usuario()['id']) { http_response_code(403); exit('Acceso denegado.'); }
$ide = (int)$c['ide'];
cabecera($c['tipo'], 'Código de verificación ' . $c['codigo_verificacion']);
?>
<p class="no-print"><button class="btn" onclick="window.print()">Imprimir / Guardar como PDF</button></p>
<div class="doc-descargable doc-tema-certificado">
 <div class="doc-print-header">
  <div>
   <span class="doc-tema-badge">Documento oficial académico</span>
   <div class="doc-print-brand">SIGAU · Secretaría Académica</div>
  </div>
  <div class="doc-print-meta">
   <b>Código:</b> <?= e($c['codigo_verificacion']) ?><br>
   <b>Emitido:</b> <?= fecha($c['fecha_emision']) ?>
  </div>
 </div>
 <h2 style="margin:0 0 6px;color:#92400e;">UNIVERSIDAD EN LÍNEA · SIGAU</h2>
 <h3 style="text-align:center;margin:8px 0 14px;color:#0f2942;"><?= e(mb_strtoupper($c['tipo'])) ?></h3>
 <p style="line-height:1.6;">La Secretaría Académica de SIGAU hace constar que <b><?= e($c['nombres'] . ' ' . $c['apellidos']) ?></b>, con cédula <?= e($c['cedula']) ?> y código de estudiante <b><?= e($c['codigo_estudiante']) ?></b>,
 está registrado(a) en la carrera <b><?= e($c['carrera']) ?></b> desde el <?= fecha($c['fecha_ingreso']) ?>, con situación académica <b><?= e($c['estado_academico']) ?></b>.</p>
<?php if ($c['tipo'] === 'Certificado de notas'):
  $rows = filas("SELECT pa.nombre periodo, cu.codigo, cu.nombre, cu.creditos, n.nota_final FROM detalle_matricula d JOIN matricula m ON m.id_matricula=d.id_matricula JOIN periodo_academico pa ON pa.id_periodo=m.id_periodo JOIN grupo_curso g ON g.id_grupo=d.id_grupo JOIN curso cu ON cu.id_curso=g.id_curso JOIN v_nota_final n ON n.id_detalle=d.id_detalle WHERE m.id_estudiante=? AND d.estado='Inscrito' AND n.nota_final IS NOT NULL ORDER BY pa.fecha_inicio, cu.codigo", [$ide]); ?>
 <table><tr><th>Período</th><th>Código</th><th>Asignatura</th><th class="num">Créd.</th><th class="num">Nota final</th></tr>
 <?php foreach ($rows as $r): ?><tr><td><?= e($r['periodo']) ?></td><td><?= e($r['codigo']) ?></td><td><?= e($r['nombre']) ?></td><td class="num"><?= (int)$r['creditos'] ?></td><td class="num"><?= nota($r['nota_final']) ?></td></tr><?php endforeach; ?></table>
 <p>Promedio general: <b><?= nota(promedio_general($ide)) ?></b> · Créditos aprobados: <b><?= creditos_aprobados($ide) ?></b> de <?= (int)$c['creditos_totales'] ?>.</p>
<?php elseif ($c['tipo'] === 'Constancia de matrícula'):
  $rows = filas("SELECT pa.nombre periodo, cu.codigo, cu.nombre, cu.creditos FROM detalle_matricula d JOIN matricula m ON m.id_matricula=d.id_matricula JOIN periodo_academico pa ON pa.id_periodo=m.id_periodo JOIN grupo_curso g ON g.id_grupo=d.id_grupo JOIN curso cu ON cu.id_curso=g.id_curso WHERE m.id_estudiante=? AND d.estado='Inscrito' AND pa.estado='Abierto' ORDER BY cu.codigo", [$ide]); ?>
 <p>Se encuentra matriculado(a) en el período vigente en las siguientes asignaturas:</p>
 <table><tr><th>Código</th><th>Asignatura</th><th class="num">Créditos</th></tr>
 <?php foreach ($rows as $r): ?><tr><td><?= e($r['codigo']) ?></td><td><?= e($r['nombre']) ?></td><td class="num"><?= (int)$r['creditos'] ?></td></tr><?php endforeach; ?></table>
<?php else: ?>
 <p>Promedio general: <b><?= nota(promedio_general($ide)) ?></b> · Créditos aprobados: <b><?= creditos_aprobados($ide) ?></b>. El(la) estudiante se encuentra en condición de <b>estudiante regular</b>.</p>
<?php endif; ?>
 <p>Finalidad: <?= e($c['motivo']) ?>. Emitido el <?= fecha($c['fecha_emision']) ?>.</p>
 <p class="muted" style="font-size:12px">Valide este documento en <?= e(((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . url('verificar.php')) ?> con el código <b><?= e($c['codigo_verificacion']) ?></b>.</p>
</div>
<?php pie();
