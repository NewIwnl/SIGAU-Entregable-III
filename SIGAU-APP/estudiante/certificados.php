<?php
require __DIR__ . '/../includes/init.php';
requiere_rol(R_EST);
$est = est_actual(); $ide = (int)$est['id_estudiante'];
$anio = anio_sel();
$TIPOS = ['Certificado de notas', 'Constancia de matrícula', 'Certificado de estudiante regular'];
$err = '';
if (es_post()) {
    verificar_csrf();
    $tipo = (string)($_POST['tipo'] ?? '');
    $motivo = preg_replace('/\s+/', ' ', trim((string)($_POST['motivo'] ?? '')));
    if (!in_array($tipo, $TIPOS, true)) $err = 'Seleccione el tipo de documento.';
    elseif (mb_strlen($motivo) < 3 || mb_strlen($motivo) > 150) $err = 'Indique la finalidad del documento (entre 3 y 150 caracteres).';
    elseif (($est['estado_academico'] ?? 'Activo') !== 'Activo') $err = 'Su estado académico actual no permite solicitar certificados.';
    else {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            if ((int)valor("SELECT COUNT(*) FROM certificado WHERE id_estudiante=? AND tipo=? AND estado='Solicitado' FOR UPDATE", [$ide, $tipo]) > 0) {
                $pdo->rollBack();
                $err = 'Ya tiene una solicitud pendiente para ese tipo de documento.';
            } else {
                do {
                    $cod = 'SIGAU-CERT-' . date('Y') . '-' . str_pad((string)random_int(1, 99999), 5, '0', STR_PAD_LEFT);
                } while ((int)valor('SELECT COUNT(*) FROM certificado WHERE codigo_verificacion=?', [$cod]) > 0);
                q("INSERT INTO certificado (id_estudiante, tipo, motivo, codigo_verificacion, fecha_solicitud, estado) VALUES (?,?,?,?,NOW(),'Solicitado')", [$ide, $tipo, mb_substr($motivo, 0, 150), $cod]);
                auditar('SOLICITUD_CERTIFICADO', 'certificado', id_insertado());
                $pdo->commit();
                flash('ok', 'Solicitud registrada con el código ' . $cod . '. El administrador académico la emitirá y la verá aquí como «Emitido».');
                redirigir('estudiante/certificados.php');
            }
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $ex;
        }
    }
}
$docs = filas('SELECT * FROM certificado WHERE id_estudiante=? AND YEAR(fecha_solicitud)=? ORDER BY fecha_solicitud DESC, id_certificado DESC', [$ide, $anio]);
$u = usuario();
$nombreEst = trim((string)($u['nombres'] ?? '') . ' ' . (string)($u['apellidos'] ?? ''));
$tipoSel = in_array($_POST['tipo'] ?? '', $TIPOS, true) ? (string)$_POST['tipo'] : $TIPOS[0];
$motivoSel = trim((string)($_POST['motivo'] ?? 'Trámite personal')) ?: 'Trámite personal';
cabecera('Certificados y constancias', 'Solicite documentos oficiales con código de verificación · Año ' . $anio);
selector_anio($anio);
?>
<div class="grid2b">
 <div>
  <div class="card"><h2>1. Configura tu documento</h2>
   <form method="post"><?= campo_csrf() ?>
    <label>Tipo de constancia</label><select name="tipo" id="cert-tipo"><?php foreach ($TIPOS as $t): ?><option <?= $tipoSel === $t ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select>
    <label>Finalidad del documento</label><input type="text" id="cert-motivo" name="motivo" maxlength="150" value="<?= e($_POST['motivo'] ?? '') ?>" placeholder="Ej.: trámite laboral" class="<?= $err ? 'error' : '' ?>">
    <?php if ($err): ?><div class="err"><?= e($err) ?></div><?php endif; ?>
    <p><button class="btn" type="submit">Solicitar documento</button></p>
   </form>
  </div>

  <div class="card"><h2>Mis documentos</h2><div class="tabla"><table><tr><th>Documento</th><th>Solicitado</th><th>Estado</th><th></th></tr>
  <?php foreach ($docs as $d): ?><tr><td><?= e($d['tipo']) ?><br><span class="muted"><?= e($d['codigo_verificacion']) ?></span></td><td><?= fecha($d['fecha_solicitud']) ?></td><td><?= chip_estado($d['estado']) ?></td>
  <td><?php if ($d['estado'] === 'Emitido'): ?><a class="btn peq" href="<?= e(url('certificado.php?codigo=' . urlencode($d['codigo_verificacion']))) ?>">Ver / imprimir</a><?php endif; ?></td></tr><?php endforeach; ?>
  <?php if (!$docs): ?><tr><td colspan="4" class="muted">No hay documentos solicitados en <?= $anio ?>.</td></tr><?php endif; ?></table></div></div>
 </div>

 <div class="cert-preview-box">
  <div style="display:flex;justify-content:space-between;font-size:0.75rem;color:#64748b;margin-bottom:10px;">
   <span>2. Revisa la información</span><span>A4 · PDF</span>
  </div>
  <article class="cert-sheet">
   <div style="display:flex;justify-content:space-between;align-items:flex-start;border-bottom:2px solid #1b436b;padding-bottom:12px;margin-bottom:16px;">
    <div style="display:flex;align-items:center;gap:10px;">
     <span class="brand-box" style="background:#1b436b;color:#fff;">S</span>
     <div><div style="font-weight:800;font-size:0.9rem;">SIGAU</div><div style="font-size:0.65rem;letter-spacing:0.08em;color:#64748b;">UNIVERSIDAD EN LÍNEA</div></div>
    </div>
    <div style="text-align:right;font-size:0.74rem;color:#475569;"><div>Secretaría</div><div>Académica</div></div>
   </div>
   <div style="font-size:0.65rem;letter-spacing:0.1em;text-transform:uppercase;color:#64748b;font-weight:700;">DOCUMENTOS ESTUDIANTILES</div>
   <h3 id="prev-titulo" style="margin:4px 0 2px;font-size:1.35rem;font-family:Georgia,serif;"><?= e($tipoSel) ?></h3>
   <div class="muted" style="margin-bottom:12px;">Panamá · Año <?= $anio ?></div>
   <p style="margin:0 0 8px;">A quien corresponda:</p>
   <p style="margin:0 0 10px;color:#334155;">La Secretaría Académica hace constar que <b><?= e($nombreEst) ?></b> (código <?= e($est['codigo_estudiante']) ?>) solicita el presente documento.</p>
   <div style="background:#f8fafc;border-left:3px solid #d97706;padding:10px 12px;margin:12px 0;">
    <div style="font-weight:700;"><?= e($nombreEst) ?></div>
    <div class="muted" id="prev-motivo">Motivo: <?= e($motivoSel) ?></div>
   </div>
   <div style="display:flex;justify-content:space-between;align-items:flex-end;margin-top:20px;padding-top:12px;border-top:1px solid #f1f5f9;">
    <div class="muted"><div style="border-top:1px solid #cbd5e1;padding-top:4px;font-weight:600;color:#334155;">Secretaría Académica</div><div>SIGAU · Panamá</div></div>
    <div class="cert-seal"><span>SIGAU</span><span style="font-size:0.54rem;">MODELO</span></div>
   </div>
  </article>
 </div>
</div>
<script>
var selTipo = document.getElementById('cert-tipo'), inpMot = document.getElementById('cert-motivo');
var outTit = document.getElementById('prev-titulo'), outMot = document.getElementById('prev-motivo');
if (selTipo && outTit) selTipo.addEventListener('change', function(){ outTit.textContent = selTipo.value; });
if (inpMot && outMot) inpMot.addEventListener('input', function(){ outMot.textContent = 'Motivo: ' + (inpMot.value.trim() || 'Trámite personal'); });
</script>
<?php pie();
