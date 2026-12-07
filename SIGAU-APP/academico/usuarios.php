<?php
require __DIR__ . '/../includes/init.php';
requiere_rol(R_ACA);
$yo = (int)usuario()['id'];

$err = []; $old = [];
if (es_post()) {
    verificar_csrf();
    $acc = (string)($_POST['accion'] ?? '');
    $idu = (int)($_POST['id_usuario'] ?? 0);
    if ($acc === 'crear') {
        $old = $_POST;
        $nom = trim((string)($_POST['nombres'] ?? '')); $ape = trim((string)($_POST['apellidos'] ?? '')); $cor = trim((string)($_POST['correo'] ?? ''));
        $ced = trim((string)($_POST['cedula'] ?? '')); $tel = trim((string)($_POST['telefono'] ?? '')); $rol = (int)($_POST['id_rol'] ?? 0);
        $esp = trim((string)($_POST['especialidad'] ?? ''));
        if ($nom === '' || mb_strlen($nom) > 80) $err['nombres'] = 'Obligatorio (máx. 80 caracteres).';
        if ($ape === '' || mb_strlen($ape) > 80) $err['apellidos'] = 'Obligatorio (máx. 80 caracteres).';
        if (!filter_var($cor, FILTER_VALIDATE_EMAIL) || mb_strlen($cor) > 120) $err['correo'] = 'Correo no válido.';
        if ($ced === '' || !cedula_valida($ced)) $err['cedula'] = 'Formato de cédula no válido (ej. 8-123-4567).';
        if (!(int)valor('SELECT COUNT(*) FROM rol WHERE id_rol=?', [$rol])) $err['id_rol'] = 'Seleccione un rol.';
        if ($tel !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $tel)) $err['telefono'] = 'Teléfono no válido.';
        if (mb_strlen($esp) > 100) $err['especialidad'] = 'Máximo 100 caracteres.';
        if (!$err) {
            $pdo = db(); $pdo->beginTransaction();
            try {
                if ((int)valor('SELECT COUNT(*) FROM usuario WHERE LOWER(correo)=LOWER(?) FOR UPDATE', [$cor]) > 0) {
                    $pdo->rollBack();
                    $err['correo'] = 'Ese correo ya está registrado.';
                } elseif ((int)valor('SELECT COUNT(*) FROM usuario WHERE cedula=? FOR UPDATE', [$ced]) > 0) {
                    $pdo->rollBack();
                    $err['cedula'] = 'Esa cédula ya está registrada.';
                } else {
                    $pw = generar_clave();
                    q("INSERT INTO usuario (id_rol,correo,contrasena_hash,nombres,apellidos,cedula,telefono,estado,intentos_fallidos) VALUES (?,?,?,?,?,?,?,'Activo',0)", [$rol, $cor, password_hash($pw, PASSWORD_DEFAULT), $nom, $ape, $ced, $tel ?: null]);
                    $nid = id_insertado();
                    asegurar_perfil($nid, $rol, $esp);
                    auditar('CREAR_USUARIO', 'usuario', $nid);
                    $pdo->commit();
                    flash('ok', 'Cuenta creada para ' . $cor . '. Contraseña temporal (se muestra una sola vez): ' . $pw);
                    redirigir('academico/usuarios.php');
                }
            } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
        }
        flash('error', 'Revise los campos marcados.');
    } elseif ($idu > 0) {
        $pdo = db(); $pdo->beginTransaction();
        try {
            $u = fila('SELECT * FROM usuario WHERE id_usuario=? FOR UPDATE', [$idu]);
            if (!$u) { $pdo->rollBack(); flash('error', 'Usuario no encontrado.'); redirigir('academico/usuarios.php'); }
            if ($idu === $yo && in_array($acc, ['bloquear', 'rol'], true)) { $pdo->rollBack(); flash('error', 'No puede bloquearse ni cambiar su propio rol.'); redirigir('academico/usuarios.php'); }
            if ($acc === 'bloquear') {
                q("UPDATE usuario SET estado='Bloqueado' WHERE id_usuario=?", [$idu]);
                auditar('BLOQUEAR_USUARIO', 'usuario', $idu);
                $pdo->commit();
                flash('ok', 'Cuenta bloqueada.');
            } elseif ($acc === 'activar') {
                q("UPDATE usuario SET estado='Activo', intentos_fallidos=0 WHERE id_usuario=?", [$idu]);
                auditar('ACTIVAR_USUARIO', 'usuario', $idu);
                $pdo->commit();
                flash('ok', 'Cuenta activada.');
            } elseif ($acc === 'rol') {
                $rol = (int)($_POST['id_rol'] ?? 0);
                if (!(int)valor('SELECT COUNT(*) FROM rol WHERE id_rol=?', [$rol])) { $pdo->rollBack(); flash('error', 'Rol no válido.'); }
                else {
                    q('UPDATE usuario SET id_rol=? WHERE id_usuario=?', [$rol, $idu]);
                    asegurar_perfil($idu, $rol);
                    auditar('CAMBIAR_ROL', 'usuario', $idu);
                    $pdo->commit();
                    flash('ok', 'Rol actualizado.');
                }
            } elseif ($acc === 'clave') {
                $pw = generar_clave();
                q("UPDATE usuario SET contrasena_hash=?, intentos_fallidos=0, estado=IF(estado='Bloqueado','Activo',estado) WHERE id_usuario=?", [password_hash($pw, PASSWORD_DEFAULT), $idu]);
                auditar('RESTABLECER_CLAVE', 'usuario', $idu);
                $pdo->commit();
                flash('ok', 'Nueva contraseña temporal para ' . $u['correo'] . ' (se muestra una sola vez): ' . $pw);
            } else {
                $pdo->rollBack();
            }
        } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
        redirigir('academico/usuarios.php');
    }
}
$roles = filas('SELECT * FROM rol ORDER BY id_rol');
$frol = (int)($_GET['rol'] ?? 0); $busq = trim((string)($_GET['q'] ?? ''));
$sql = 'SELECT u.*, r.nombre AS rol FROM usuario u JOIN rol r ON r.id_rol=u.id_rol WHERE 1=1'; $par = [];
if ($frol) { $sql .= ' AND u.id_rol=?'; $par[] = $frol; }
if ($busq !== '') {
    $escBusq = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], mb_substr($busq, 0, 80));
    $sql .= " AND (u.nombres LIKE ? ESCAPE '\\\\' OR u.apellidos LIKE ? ESCAPE '\\\\' OR u.correo LIKE ? ESCAPE '\\\\')";
    $par = array_merge($par, ["%$escBusq%", "%$escBusq%", "%$escBusq%"]);
}
$usuarios = filas($sql . ' ORDER BY u.id_rol, u.apellidos, u.nombres', $par);
function campo_err(array $err, string $k): string { return isset($err[$k]) ? '<div class="err">' . e($err[$k]) . '</div>' : ''; }
cabecera('Usuarios y roles', 'Directorio de la comunidad universitaria, creación de cuentas y control de acceso');
?>
<div class="card"><h2>Nueva cuenta</h2><form method="post" autocomplete="off"><?= campo_csrf() ?><input type="hidden" name="accion" value="crear">
 <div class="fila">
  <div><label>Nombres *</label><input type="text" name="nombres" value="<?= e($old['nombres'] ?? '') ?>" class="<?= isset($err['nombres']) ? 'error' : '' ?>"><?= campo_err($err, 'nombres') ?></div>
  <div><label>Apellidos *</label><input type="text" name="apellidos" value="<?= e($old['apellidos'] ?? '') ?>" class="<?= isset($err['apellidos']) ? 'error' : '' ?>"><?= campo_err($err, 'apellidos') ?></div>
  <div><label>Correo institucional *</label><input type="text" name="correo" value="<?= e($old['correo'] ?? '') ?>" placeholder="nombre.apellido@sigau.edu.pa" class="<?= isset($err['correo']) ? 'error' : '' ?>"><?= campo_err($err, 'correo') ?></div>
 </div><div class="fila">
  <div><label>Cédula *</label><input type="text" name="cedula" value="<?= e($old['cedula'] ?? '') ?>" class="<?= isset($err['cedula']) ? 'error' : '' ?>"><?= campo_err($err, 'cedula') ?></div>
  <div><label>Teléfono</label><input type="text" name="telefono" value="<?= e($old['telefono'] ?? '') ?>" class="<?= isset($err['telefono']) ? 'error' : '' ?>"><?= campo_err($err, 'telefono') ?></div>
  <div><label>Rol *</label><select name="id_rol"><?php foreach ($roles as $r): ?><option value="<?= (int)$r['id_rol'] ?>" <?= (int)($old['id_rol'] ?? 1) === (int)$r['id_rol'] ? 'selected' : '' ?>><?= e($r['nombre']) ?></option><?php endforeach; ?></select><?= campo_err($err, 'id_rol') ?></div>
  <div><label>Especialidad (solo docentes)</label><input type="text" name="especialidad" value="<?= e($old['especialidad'] ?? '') ?>"></div>
 </div>
 <p class="muted">El sistema genera una contraseña temporal y la muestra una sola vez para entregarla al usuario.</p>
 <button class="btn" type="submit">Crear cuenta</button></form></div>
<div class="card"><h2>Directorio</h2>
 <form method="get" class="fila no-print"><div><label>Buscar</label><input type="text" name="q" value="<?= e($busq) ?>" placeholder="Nombre o correo"></div>
 <div><label>Rol</label><select name="rol"><option value="0">Todos</option><?php foreach ($roles as $r): ?><option value="<?= (int)$r['id_rol'] ?>" <?= $frol === (int)$r['id_rol'] ? 'selected' : '' ?>><?= e($r['nombre']) ?></option><?php endforeach; ?></select></div>
 <div style="flex:0"><button class="btn sec">Filtrar</button></div></form>
 <div class="tabla" style="margin-top:14px"><table><tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Estado</th><th>Último acceso</th><th>Acciones</th></tr>
 <?php foreach ($usuarios as $u): $esYo = (int)$u['id_usuario'] === $yo; ?>
 <tr><td><?= e($u['nombres'] . ' ' . $u['apellidos']) ?></td><td><?= e($u['correo']) ?></td><td><?= e($u['rol']) ?></td><td><?= chip_estado($u['estado']) ?></td><td><?= fecha_hora($u['ultimo_acceso']) ?></td>
 <td class="acciones">
  <?php if (!$esYo): ?>
  <form class="inline" method="post"><?= campo_csrf() ?><input type="hidden" name="id_usuario" value="<?= (int)$u['id_usuario'] ?>"><input type="hidden" name="accion" value="rol">
   <select name="id_rol"><?php foreach ($roles as $r): ?><option value="<?= (int)$r['id_rol'] ?>" <?= (int)$r['id_rol'] === (int)$u['id_rol'] ? 'selected' : '' ?>><?= e($r['nombre']) ?></option><?php endforeach; ?></select><button class="btn peq sec">Cambiar rol</button></form>
  <form class="inline" method="post"><?= campo_csrf() ?><input type="hidden" name="id_usuario" value="<?= (int)$u['id_usuario'] ?>">
   <?php if ($u['estado'] === 'Activo'): ?><button class="btn peq rojo" name="accion" value="bloquear">Bloquear</button><?php else: ?><button class="btn peq" name="accion" value="activar">Activar</button><?php endif; ?></form>
  <?php endif; ?>
  <form class="inline" method="post" onsubmit="return confirm('¿Generar una nueva contraseña temporal?')"><?= campo_csrf() ?><input type="hidden" name="id_usuario" value="<?= (int)$u['id_usuario'] ?>"><button class="btn peq sec" name="accion" value="clave">Restablecer clave</button></form>
 </td></tr><?php endforeach; ?>
 <?php if (!$usuarios): ?><tr><td colspan="6" class="muted">Sin resultados.</td></tr><?php endif; ?></table></div></div>
<?php pie();
