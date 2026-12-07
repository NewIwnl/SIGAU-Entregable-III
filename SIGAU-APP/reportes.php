<?php
// Reportes gerenciales (administrador académico) y de recaudación (administrador financiero)
require __DIR__ . '/includes/init.php';
requiere_rol(R_ACA, R_FIN);
marcar_vencidas();
$notaApr = (float)NOTA_APROBACION;
$R = [
 'rendimiento' => ['Rendimiento por curso', "SELECT cu.codigo AS Codigo, cu.nombre AS Asignatura, COUNT(DISTINCT d.id_detalle) AS Inscritos, ROUND(AVG(n.nota_final),1) AS Promedio, SUM(CASE WHEN n.nota_final>=" . $notaApr . " THEN 1 ELSE 0 END) AS Aprobados, SUM(CASE WHEN n.nota_final<" . $notaApr . " THEN 1 ELSE 0 END) AS Reprobados FROM grupo_curso g JOIN curso cu ON cu.id_curso=g.id_curso LEFT JOIN detalle_matricula d ON d.id_grupo=g.id_grupo AND d.estado='Inscrito' LEFT JOIN v_nota_final n ON n.id_detalle=d.id_detalle GROUP BY cu.codigo, cu.nombre ORDER BY cu.codigo"],
 'desercion' => ['Deserción por período', "SELECT pa.nombre AS Periodo, COUNT(*) AS Inscripciones, SUM(CASE WHEN d.estado='Retirado' THEN 1 ELSE 0 END) AS Retiros, ROUND(100*SUM(CASE WHEN d.estado='Retirado' THEN 1 ELSE 0 END)/NULLIF(COUNT(*),0),1) AS Desercion_pct FROM detalle_matricula d JOIN matricula m ON m.id_matricula=d.id_matricula JOIN periodo_academico pa ON pa.id_periodo=m.id_periodo GROUP BY pa.nombre ORDER BY pa.nombre"],
 'oferta' => ['Oferta de grupos y conflictos', "SELECT pa.nombre AS Periodo, cu.codigo AS Codigo, cu.nombre AS Asignatura, g.codigo_grupo AS Grupo, CONCAT(du.nombres,' ',du.apellidos) AS Docente, g.cupo_maximo AS Cupo_maximo, g.cupo_disponible AS Cupo_disponible, CASE WHEN g.id_docente IS NULL THEN 'Sin docente asignado' WHEN EXISTS (SELECT 1 FROM grupo_curso g2 JOIN horario h2 ON h2.id_grupo=g2.id_grupo JOIN horario h1 ON h1.id_grupo=g.id_grupo WHERE g2.id_periodo=g.id_periodo AND g2.id_docente=g.id_docente AND g2.id_grupo<>g.id_grupo AND h2.dia_semana=h1.dia_semana AND h2.hora_inicio<h1.hora_fin AND h2.hora_fin>h1.hora_inicio) THEN 'Conflicto de docente' ELSE 'Sin conflicto' END AS Estado FROM grupo_curso g JOIN periodo_academico pa ON pa.id_periodo=g.id_periodo JOIN curso cu ON cu.id_curso=g.id_curso LEFT JOIN docente d ON d.id_docente=g.id_docente LEFT JOIN usuario du ON du.id_usuario=d.id_usuario ORDER BY pa.fecha_inicio DESC, cu.codigo"],
 'directorio' => ['Directorio de usuarios y roles', "SELECT CONCAT(u.nombres,' ',u.apellidos) AS Nombre, u.correo AS Correo, r.nombre AS Rol, u.estado AS Estado, u.ultimo_acceso AS Ultimo_acceso FROM usuario u JOIN rol r ON r.id_rol=u.id_rol ORDER BY r.id_rol, u.apellidos"],
 'recaudacion' => ['Recaudación y cartera por período', "SELECT COALESCE(pa.nombre,'Trámites (sin matrícula)') AS Periodo, SUM(o.monto) AS Facturado, COALESCE(SUM(pg.conciliado),0) AS Recaudado, COALESCE(SUM(pg.en_proceso),0) AS En_conciliacion, SUM(o.monto)-COALESCE(SUM(pg.conciliado),0)-COALESCE(SUM(pg.en_proceso),0) AS Cartera FROM orden_pago o LEFT JOIN matricula m ON m.id_matricula=o.id_matricula LEFT JOIN periodo_academico pa ON pa.id_periodo=m.id_periodo LEFT JOIN (SELECT id_orden, SUM(CASE WHEN estado_conciliacion='Conciliado' THEN monto ELSE 0 END) AS conciliado, SUM(CASE WHEN estado_conciliacion='En proceso' THEN monto ELSE 0 END) AS en_proceso FROM pago GROUP BY id_orden) pg ON pg.id_orden=o.id_orden WHERE o.estado<>'Cancelada' GROUP BY COALESCE(pa.nombre,'Trámites (sin matrícula)') ORDER BY Periodo"],
 'conciliacion' => ['Conciliación de pagos', "SELECT p.referencia_pasarela AS Referencia, o.concepto AS Concepto, CONCAT(u.nombres,' ',u.apellidos) AS Estudiante, p.metodo_pago AS Metodo, p.monto AS Monto_pagado, o.monto AS Monto_orden, p.estado_conciliacion AS Estado, p.fecha_pago AS Fecha FROM pago p JOIN orden_pago o ON o.id_orden=p.id_orden JOIN estudiante e ON e.id_estudiante=o.id_estudiante JOIN usuario u ON u.id_usuario=e.id_usuario ORDER BY p.fecha_pago DESC"],
 'morosidad' => ['Cartera vencida (morosidad)', "SELECT e.codigo_estudiante AS Codigo, CONCAT(u.nombres,' ',u.apellidos) AS Estudiante, o.concepto AS Concepto, o.fecha_vencimiento AS Vencimiento, o.monto AS Monto, o.monto-COALESCE((SELECT SUM(p.monto) FROM pago p WHERE p.id_orden=o.id_orden AND p.estado_conciliacion IN ('Conciliado','En proceso')),0) AS Saldo FROM orden_pago o JOIN estudiante e ON e.id_estudiante=o.id_estudiante JOIN usuario u ON u.id_usuario=e.id_usuario WHERE o.estado='Vencida' ORDER BY o.fecha_vencimiento"],
];
$rol = (int)usuario()['rol'];
$orden = $rol === R_FIN ? ['recaudacion','conciliacion','morosidad','rendimiento','desercion','oferta','directorio'] : ['rendimiento','desercion','oferta','directorio','recaudacion','conciliacion','morosidad'];
$sel = is_string($_GET['r'] ?? null) ? $_GET['r'] : $orden[0];
if (!isset($R[$sel])) $sel = $orden[0];
$rows = filas($R[$sel][1]);
if (isset($_GET['xlsx']) || isset($_GET['csv'])) {
    require __DIR__ . '/includes/exportar.php';
    $nombre = 'sigau_' . $sel . '_' . date('Ymd');
    auditar('EXPORTAR_REPORTE', 'reporte', null);
    if (isset($_GET['xlsx']) && xlsx_descargar($nombre, $R[$sel][0], $rows)) exit;
    csv_descargar($nombre, $rows);
    exit;
}
$ind = [
 'Estudiantes activos' => (int)valor("SELECT COUNT(*) FROM estudiante WHERE estado_academico='Activo'"),
 'Grupos del período abierto' => (int)valor("SELECT COUNT(*) FROM grupo_curso g JOIN periodo_academico p ON p.id_periodo=g.id_periodo WHERE p.estado='Abierto'"),
 'Promedio académico' => nota(valor('SELECT ROUND(AVG(nota_final),1) FROM v_nota_final')),
 'Recaudo total' => money(valor("SELECT COALESCE(SUM(monto),0) FROM pago WHERE estado_conciliacion='Conciliado'")),
];
cabecera($rol === R_FIN ? 'Reportes de recaudación' : 'Reportes gerenciales', 'Consulte, imprima o exporte a Excel');
?>
<div class="kpis"><?php foreach ($ind as $k => $v): ?><div class="kpi"><b><?= e($v) ?></b><span><?= e($k) ?></span></div><?php endforeach; ?></div>
<div class="card no-print"><div class="acciones">
<?php foreach ($orden as $k): ?><a class="btn peq <?= $k === $sel ? '' : 'sec' ?>" href="?r=<?= e($k) ?>"><?= e($R[$k][0]) ?></a><?php endforeach; ?>
</div></div>
<div class="card"><h2><?= e($R[$sel][0]) ?></h2>
<div class="acciones no-print" style="margin-bottom:12px"><a class="btn peq" href="?r=<?= e($sel) ?>&xlsx=1">Descargar Excel (.xlsx)</a><a class="btn peq sec" href="?r=<?= e($sel) ?>&csv=1">Descargar CSV</a><button class="btn peq sec" onclick="window.print()">Imprimir / PDF</button></div>
<div class="tabla"><table>
<?php if (!$rows): ?><tr><td>No hay datos para este reporte.</td></tr><?php else: ?>
<tr><?php foreach (array_keys($rows[0]) as $k): ?><th><?= e(str_replace('_', ' ', $k)) ?></th><?php endforeach; ?></tr>
<?php foreach ($rows as $r): ?><tr><?php foreach ($r as $k => $v):
   $esEstado = in_array($k, ['Estado'], true);
   $esDinero = in_array($k, ['Facturado','Recaudado','En_conciliacion','Cartera','Monto_pagado','Monto_orden','Monto','Saldo'], true); ?>
 <td class="<?= $esDinero ? 'num' : '' ?>"><?= $esEstado ? chip_estado($v) : ($esDinero ? e(money($v)) : e($v === null ? '—' : (preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}:\d{2})?$/', (string)$v) ? date(strlen((string)$v) > 10 ? 'd/m/Y H:i' : 'd/m/Y', strtotime((string)$v)) : $v))) ?></td><?php endforeach; ?></tr><?php endforeach; endif; ?>
</table></div></div>
<?php pie();
