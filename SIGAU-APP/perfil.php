<?php
require __DIR__ . '/includes/init.php';
requiere_login();
$uid = (int)usuario()['id']; $rol = (int)usuario()['rol'];

if (es_post() && ($_POST['campo'] ?? '') !== '') {
    header('Content-Type: application/json; charset=utf-8');
    verificar_csrf();
    $campo = (string)$_POST['campo']; $val = trim((string)($_POST['valor'] ?? ''));
    $fail = function (string $m) { echo json_encode(['ok' => false, 'msg' => $m]); exit; };
    $pdo = db();
    $pdo->beginTransaction();
    try {
        switch ($campo) {
            case 'nombres': case 'apellidos':
                if ($val === '' || mb_strlen($val) > 80) { $pdo->rollBack(); $fail('Este campo es obligatorio (máx. 80 caracteres).'); }
                q("UPDATE usuario SET $campo=? WHERE id_usuario=?", [$val, $uid]); break;
            case 'correo':
                if (!filter_var($val, FILTER_VALIDATE_EMAIL) || mb_strlen($val) > 120) { $pdo->rollBack(); $fail('Correo no válido.'); }
                if ((int)valor('SELECT COUNT(*) FROM usuario WHERE correo=? AND id_usuario<>?', [$val, $uid]) > 0) { $pdo->rollBack(); $fail('Ese correo ya está en uso.'); }
                q('UPDATE usuario SET correo=? WHERE id_usuario=?', [$val, $uid]); break;
            case 'cedula':
                if (!cedula_valida($val)) { $pdo->rollBack(); $fail('Formato de cédula no válido (ej. 8-123-4567).'); }
                if ((int)valor('SELECT COUNT(*) FROM usuario WHERE cedula=? AND id_usuario<>?', [$val, $uid]) > 0) { $pdo->rollBack(); $fail('Esa cédula ya está registrada.'); }
                q('UPDATE usuario SET cedula=? WHERE id_usuario=?', [$val, $uid]); break;
            case 'telefono':
                if ($val !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $val)) { $pdo->rollBack(); $fail('Teléfono no válido.'); }
                q('UPDATE usuario SET telefono=? WHERE id_usuario=?', [$val === '' ? null : $val, $uid]); break;
            case 'especialidad':
                if ($rol !== R_DOC) { $pdo->rollBack(); $fail('Campo no permitido.'); }
                if (mb_strlen($val) > 100) { $pdo->rollBack(); $fail('Máximo 100 caracteres.'); }
                q('UPDATE docente SET especialidad=? WHERE id_usuario=?', [$val === '' ? null : $val, $uid]); break;
            case 'id_carrera':
                if ($rol !== R_EST) { $pdo->rollBack(); $fail('Campo no permitido.'); }
                if (!ctype_digit($val) || !valor("SELECT COUNT(*) FROM carrera WHERE id_carrera=? AND estado='Activa'", [(int)$val])) { $pdo->rollBack(); $fail('Seleccione una carrera válida.'); }
                q('UPDATE estudiante SET id_carrera=? WHERE id_usuario=?', [(int)$val, $uid]); break;
            default: $pdo->rollBack(); $fail('Campo no permitido.');
        }
        $n = fila('SELECT nombres, apellidos, correo FROM usuario WHERE id_usuario=?', [$uid]);
        auditar('ACTUALIZAR_PERFIL', 'usuario', $uid);
        $pdo->commit();
        $_SESSION['u']['nombres'] = $n['nombres']; $_SESSION['u']['apellidos'] = $n['apellidos']; $_SESSION['u']['correo'] = $n['correo'];
        $ini = mb_strtoupper(mb_substr($n['nombres'], 0, 1) . mb_substr($n['apellidos'], 0, 1));
        echo json_encode(['ok' => true, 'nombre' => $n['nombres'] . ' ' . $n['apellidos'], 'correo' => $n['correo'], 'ini' => $ini]);
        exit;
    } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
}

$errClave = '';
if (es_post() && ($_POST['accion'] ?? '') === 'clave') {
    verificar_csrf();
    $act = $_POST['actual'] ?? ''; $nue = $_POST['nueva'] ?? ''; $con = $_POST['confirma'] ?? '';
    $hash = valor('SELECT contrasena_hash FROM usuario WHERE id_usuario=?', [$uid]);
    if (!is_string($hash) || !password_verify($act, $hash))  $errClave = 'La contraseña actual no es correcta.';
    elseif (!clave_valida($nue))         $errClave = 'La nueva contraseña debe tener al menos 8 caracteres, con letras y números.';
    elseif ($nue !== $con)               $errClave = 'Las contraseñas no coinciden.';
    else {
        $pdo = db(); $pdo->beginTransaction();
        try {
            q('UPDATE usuario SET contrasena_hash=? WHERE id_usuario=?', [password_hash($nue, PASSWORD_DEFAULT), $uid]);
            auditar('CAMBIO_CLAVE', 'usuario', $uid);
            $pdo->commit();
            session_regenerate_id(true);
            $_SESSION['csrf'] = bin2hex(random_bytes(16));
            flash('ok', 'Contraseña actualizada correctamente.');
            redirigir('perfil.php');
        } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
    }
}
$u = fila('SELECT u.*, r.nombre AS rol FROM usuario u JOIN rol r ON r.id_rol=u.id_rol WHERE u.id_usuario=?', [$uid]);
$est = $rol === R_EST ? est_actual() : null;
$doc = $rol === R_DOC ? doc_actual() : null;
$carreras = $rol === R_EST ? filas("SELECT id_carrera, nombre FROM carrera WHERE estado='Activa' ORDER BY nombre") : [];
$iniPerfil = mb_strtoupper(mb_substr((string)$u['nombres'], 0, 1) . mb_substr((string)$u['apellidos'], 0, 1));
$qrRel = 'assets/img/carnet-qr.png';
$tieneQr = is_file(__DIR__ . '/' . $qrRel);
cabecera('Mi perfil', 'Datos personales, contraseña y carnet digital');
?>
<style>.est{font-size:12px;min-height:16px;margin-top:3px;color:#64748b}.est.okk{color:#15803d}.est.bad{color:#b91c1c}</style>
<div class="grid2b">
 <div>
  <div class="card"><h2>Datos personales</h2>
   <?php
   $campos = [['nombres', 'Nombres', $u['nombres']], ['apellidos', 'Apellidos', $u['apellidos']], ['correo', 'Correo institucional', $u['correo']], ['cedula', 'Cédula', $u['cedula']], ['telefono', 'Teléfono', $u['telefono']]];
   if ($doc) $campos[] = ['especialidad', 'Especialidad', $doc['especialidad']];
   foreach ($campos as [$k, $et, $val]): ?>
    <label for="c-<?= $k ?>"><?= e($et) ?></label>
    <input type="text" id="c-<?= $k ?>" data-campo="<?= $k ?>" value="<?= e($val) ?>">
    <div class="est" id="est-<?= $k ?>"></div>
   <?php endforeach; ?>
   <?php if ($est): ?>
    <label for="c-id_carrera">Carrera</label>
    <select id="c-id_carrera" data-campo="id_carrera"><?php foreach ($carreras as $c): ?><option value="<?= (int)$c['id_carrera'] ?>" <?= (int)$c['id_carrera'] === (int)$est['id_carrera'] ? 'selected' : '' ?>><?= e($c['nombre']) ?></option><?php endforeach; ?></select>
    <div class="est" id="est-id_carrera"></div>
   <?php endif; ?>
   <label>Rol</label><input type="text" value="<?= e($u['rol']) ?>" readonly>
  </div>

  <div class="card"><h2>Cambiar contraseña</h2>
   <form method="post" autocomplete="off"><?= campo_csrf() ?><input type="hidden" name="accion" value="clave">
    <label>Contraseña actual</label><input type="password" name="actual" required>
    <div class="fila">
     <div><label>Nueva contraseña</label><input type="password" name="nueva" required></div>
     <div><label>Confirmar</label><input type="password" name="confirma" required></div>
    </div>
    <?php if ($errClave): ?><div class="err"><?= e($errClave) ?></div><?php endif; ?>
    <p class="muted">Mínimo 8 caracteres con letras y números.</p>
    <p><button class="btn sec" type="submit">Actualizar contraseña</button></p>
   </form>
  </div>
 </div>

 <aside class="card" style="text-align:center;">
  <h2 style="text-align:left;">Carnet digital</h2>
  <div class="carnet-navy">
   <div style="font-size:0.68rem;letter-spacing:0.12em;opacity:0.85;">SIGAU · <?= e(mb_strtoupper((string)$u['rol'])) ?></div>
   <div class="carnet-avatar" id="carnet-ini"><?= e($iniPerfil) ?></div>
   <div style="font-weight:700;font-size:1.05rem;" id="carnet-nom"><?= e(trim($u['nombres'] . ' ' . $u['apellidos'])) ?></div>
   <div style="font-size:0.78rem;opacity:0.85;margin-top:2px;"><?= e($est['codigo_estudiante'] ?? ($doc['codigo_docente'] ?? 'SIGAU')) ?> · <?= e($u['cedula']) ?></div>
   <div class="carnet-qr">
    <?php if ($tieneQr): ?>
     <img src="<?= e(url($qrRel)) ?>" alt="Código QR de verificación">
    <?php else: ?>
     <span class="muted">QR en assets/img/carnet-qr.png</span>
    <?php endif; ?>
   </div>
  </div>
  <div class="muted" style="margin-top:12px;">Vigente hasta 31/12/2026</div>
 </aside>
</div>
<script>
var CSRF = <?= json_encode(csrf()) ?>;
document.querySelectorAll('[data-campo]').forEach(function (el) {
  el.addEventListener('change', function () {
    var k = el.getAttribute('data-campo'), st = document.getElementById('est-' + k);
    var fd = new FormData(); fd.append('csrf', CSRF); fd.append('campo', k); fd.append('valor', el.value);
    st.className = 'est'; st.textContent = 'Guardando…';
    fetch('perfil.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j.ok) {
          st.className = 'est okk'; st.textContent = '✓ Guardado en la base de datos'; el.classList.remove('error');
          var a = document.getElementById('tb-nombre'); if (a) a.textContent = j.nombre;
          var b = document.getElementById('tb-avatar'); if (b) b.textContent = j.ini;
          var c = document.getElementById('sb-nombre'); if (c) c.textContent = j.nombre;
          var d = document.getElementById('sb-correo'); if (d) d.textContent = j.correo;
          var e1 = document.getElementById('sb-avatar'); if (e1) e1.textContent = j.ini;
          var e2 = document.getElementById('carnet-nom'); if (e2) e2.textContent = j.nombre;
          var e3 = document.getElementById('carnet-ini'); if (e3) e3.textContent = j.ini;
        } else { st.className = 'est bad'; st.textContent = j.msg; el.classList.add('error'); }
      })
      .catch(function () { st.className = 'est bad'; st.textContent = 'No se pudo guardar. Verifique su conexión.'; });
  });
});
</script>
<?php pie();
