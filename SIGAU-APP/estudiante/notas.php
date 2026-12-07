<?php
require __DIR__ . '/../includes/init.php';
requiere_rol(R_EST);
$est = est_actual(); $ide = (int)$est['id_estudiante'];
$anio = anio_sel();
$rows = filas("SELECT pa.nombre AS periodo, pa.fecha_inicio, cu.codigo, cu.nombre AS asignatura, cu.creditos,
  MAX(CASE WHEN c.tipo_evaluacion='Parcial 1' THEN c.nota END) AS p1,
  MAX(CASE WHEN c.tipo_evaluacion='Parcial 2' THEN c.nota END) AS p2,
  MAX(CASE WHEN c.tipo_evaluacion='Final' THEN c.nota END) AS fin, n.nota_final
  FROM detalle_matricula d JOIN matricula m ON m.id_matricula=d.id_matricula JOIN periodo_academico pa ON pa.id_periodo=m.id_periodo
  JOIN grupo_curso g ON g.id_grupo=d.id_grupo JOIN curso cu ON cu.id_curso=g.id_curso
  LEFT JOIN calificacion c ON c.id_detalle=d.id_detalle LEFT JOIN v_nota_final n ON n.id_detalle=d.id_detalle
  WHERE m.id_estudiante=? AND YEAR(pa.fecha_inicio)=? AND d.estado='Inscrito'
  GROUP BY d.id_detalle, pa.nombre, pa.fecha_inicio, cu.codigo, cu.nombre, cu.creditos, n.nota_final
  ORDER BY pa.fecha_inicio DESC, cu.codigo", [$ide, $anio]);
$porPeriodo = [];
foreach ($rows as $r) $porPeriodo[$r['periodo']][] = $r;
$apr = creditos_aprobados($ide);
$tot = max(1, (int)($est['creditos_totales'] ?? 120));
$pct = min(100, max(0, (int)round(100 * $apr / $tot)));
$conNota = array_values(array_filter($rows, fn($r) => $r['nota_final'] !== null));
$promAnio = $conNota ? round(array_sum(array_column($conNota, 'nota_final')) / count($conNota), 1) : null;
$promGen = promedio_general($ide);
$profes = filas("SELECT DISTINCT pa.nombre AS periodo, cu.nombre AS curso, CONCAT(u.nombres,' ',u.apellidos) AS docente, u.correo FROM detalle_matricula d JOIN matricula m ON m.id_matricula=d.id_matricula JOIN periodo_academico pa ON pa.id_periodo=m.id_periodo JOIN grupo_curso g ON g.id_grupo=d.id_grupo JOIN curso cu ON cu.id_curso=g.id_curso JOIN docente dd ON dd.id_docente=g.id_docente JOIN usuario u ON u.id_usuario=dd.id_usuario WHERE m.id_estudiante=? AND YEAR(pa.fecha_inicio)=? AND d.estado='Inscrito' ORDER BY pa.nombre, cu.nombre", [$ide, $anio]);
$u = usuario();
cabecera('Notas y avance académico', 'Año ' . $anio . ' · Parcial 1 (30 %), Parcial 2 (30 %) y Final (40 %)');
selector_anio($anio);
?>
<div class="doc-print-header print-only-header">
 <div>
  <span class="doc-tema-badge" style="background:#dbeafe;color:#1e3a8a;">Historial académico</span>
  <div class="doc-print-brand">SIGAU · Universidad en Línea</div>
 </div>
 <div class="doc-print-meta">
  <b>Estudiante:</b> <?= e(trim(($u['nombres'] ?? '') . ' ' . ($u['apellidos'] ?? ''))) ?> (<?= e($est['codigo_estudiante']) ?>)<br>
  <b>Año consultado:</b> <?= (int)$anio ?> · <b>Emitido:</b> <?= date('d/m/Y H:i') ?>
 </div>
</div>
<div class="kpis">
 <div class="kpi"><b><?= nota($promAnio) ?></b><span>Promedio de <?= $anio ?></span></div>
 <div class="kpi"><b><?= $apr ?></b><span>Créditos aprobados (acumulado)</span></div>
 <div class="kpi"><b><?= $pct ?>%</b><span>Avance de la carrera</span><div class="barra-avance"><div class="barra-avance-fill" style="width:<?= $pct ?>%"></div></div></div>
</div>

<div class="notas-layout">
 <div>
  <?php foreach ($porPeriodo as $nombre => $lista): ?>
  <div class="card">
   <h2>Período <?= e($nombre) ?></h2>
   <div class="tabla"><table>
    <tr><th>Código</th><th>Asignatura</th><th class="num">Cr.</th><th class="num">Parcial 1</th><th class="num">Parcial 2</th><th class="num">Final</th><th class="num">Nota final</th><th>Estado</th></tr>
    <?php foreach ($lista as $r): $nf = $r['nota_final']; ?>
    <tr>
     <td><?= e($r['codigo']) ?></td>
     <td><?= e($r['asignatura']) ?></td>
     <td class="num"><?= (int)$r['creditos'] ?></td>
     <td class="num"><?= nota($r['p1']) ?></td>
     <td class="num"><?= nota($r['p2']) ?></td>
     <td class="num"><?= nota($r['fin']) ?></td>
     <td class="num"><b><?= nota($nf) ?></b></td>
     <td><?= $nf === null ? chip_estado('En curso') : chip_estado((float)$nf >= NOTA_APROBACION ? 'Aprobada' : 'Reprobada') ?></td>
    </tr>
    <?php endforeach; ?>
   </table></div>
  </div>
  <?php endforeach; if (!$porPeriodo): ?><div class="aviso info">No tiene asignaturas registradas en <?= $anio ?>.</div><?php endif; ?>

  <?php if ($profes): ?>
  <div class="card">
   <h2>Mis profesores (<?= $anio ?>)</h2>
   <div class="tabla"><table>
    <tr><th>Período</th><th>Asignatura</th><th>Docente</th><th>Correo</th></tr>
    <?php foreach ($profes as $p): ?><tr><td><?= e($p['periodo']) ?></td><td><?= e($p['curso']) ?></td><td><?= e($p['docente']) ?></td><td><?= e($p['correo']) ?></td></tr><?php endforeach; ?>
   </table></div>
  </div>
  <?php endif; ?>
 </div>

 <aside class="resumen-card">
  <h2>Resumen académico</h2>
  <div class="resumen-fila"><span>Estudiante</span><b><?= e(trim(($u['nombres'] ?? '') . ' ' . ($u['apellidos'] ?? ''))) ?></b></div>
  <div class="resumen-fila"><span>Código</span><b><?= e($est['codigo_estudiante']) ?></b></div>
  <div class="resumen-fila"><span>Promedio general</span><b><?= nota($promGen) ?></b></div>
  <div class="resumen-fila"><span>Créditos aprobados</span><b><?= $apr ?> / <?= (int)$tot ?></b></div>
  <div style="margin-top:10px;">
   <div style="display:flex;justify-content:space-between;font-size:0.8rem;"><span>Avance del plan</span><b><?= $pct ?>%</b></div>
   <div class="barra-avance"><div class="barra-avance-fill" style="width:<?= $pct ?>%"></div></div>
  </div>
  <div class="no-print" style="margin-top:18px;">
   <button class="btn" style="width:100%" type="button" onclick="window.print()">Descargar / imprimir historial</button>
  </div>
 </aside>
</div>
<?php pie();
