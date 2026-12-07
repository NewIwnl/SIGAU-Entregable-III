<?php
// Registro público de estudiantes nuevos (RF-01). Solo crea cuentas con rol Estudiante.
require __DIR__ . '/includes/init.php';
if (usuario()) redirigir(inicio_rol(usuario()['rol']));
$err = [];
$v = ['nombres' => '', 'apellidos' => '', 'cedula' => '', 'telefono' => '', 'id_carrera' => ''];
$carreras = filas("SELECT id_carrera, nombre FROM carrera WHERE estado='Activa' ORDER BY nombre");

if (es_post()) {
    verificar_csrf();
    foreach ($v as $k => $_) $v[$k] = trim($_POST[$k] ?? '');
    $c1 = $_POST['clave'] ?? '';
    $c2 = $_POST['confirma'] ?? '';
    if ($v['nombres'] === '' || mb_strlen($v['nombres']) > 80) $err['nombres'] = 'Ingrese sus nombres.';
    if ($v['apellidos'] === '' || mb_strlen($v['apellidos']) > 80) $err['apellidos'] = 'Ingrese sus apellidos.';
    if (!cedula_valida($v['cedula'])) $err['cedula'] = 'Formato de cédula no válido (ej. 8-000-0000).';
    if ($v['telefono'] !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $v['telefono'])) {
        $err['telefono'] = 'Teléfono no válido.';
    }
    if ($v['id_carrera'] !== '' && (!ctype_digit($v['id_carrera']) || !valor("SELECT COUNT(*) FROM carrera WHERE id_carrera=? AND estado='Activa'", [(int)$v['id_carrera']]))) {
        $err['id_carrera'] = 'Seleccione una carrera válida.';
    }
    if (!clave_valida($c1)) $err['clave'] = 'La contraseña debe tener al menos 8 caracteres, con letras y números.';
    elseif ($c1 !== $c2) $err['confirma'] = 'Las contraseñas no coinciden.';

    if (!$err) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            if ((int)valor('SELECT COUNT(*) FROM usuario WHERE cedula=? FOR UPDATE', [$v['cedula']]) > 0) {
                $pdo->rollBack();
                $err['cedula'] = 'Ya existe una cuenta con esa cédula.';
            } else {
                $correo = correo_institucional($v['nombres'], $v['apellidos']);
                $idCar = $v['id_carrera'] !== '' ? (int)$v['id_carrera'] : null;
                q("INSERT INTO usuario (id_rol,correo,contrasena_hash,nombres,apellidos,cedula,telefono,estado,intentos_fallidos) VALUES (?,?,?,?,?,?,?,'Activo',0)",
                  [R_EST, $correo, password_hash($c1, PASSWORD_DEFAULT), $v['nombres'], $v['apellidos'], $v['cedula'], $v['telefono'] ?: null]);
                $idu = id_insertado();
                asegurar_perfil($idu, R_EST, '', $idCar);
                auditar('REGISTRO_ESTUDIANTE', 'usuario', $idu, $idu);
                notificar($idu, 'Bienvenido a SIGAU', 'Su cuenta fue creada. Ya puede matricular asignaturas en el período abierto.');
                $pdo->commit();
                flash('ok', 'Cuenta creada. Su correo institucional para iniciar sesión es: ' . $correo);
                redirigir('login.php');
            }
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $ex;
        }
    }
}
function re(array $err, string $k): string { return isset($err[$k]) ? '<div style="color:#b91c1c;font-size:0.75rem;margin-top:4px;">' . e($err[$k]) . '</div>' : ''; }
$bgRel = is_file(__DIR__ . '/assets/img/signup_campus.png') ? 'assets/img/signup_campus.png' : 'assets/img/login_campus.jpg';
$bgStyle = is_file(__DIR__ . '/' . $bgRel) ? ' style="background-image: url(\'' . e(url($bgRel)) . '\'); background-position: center center; background-size: cover;"' : '';
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Crear usuario · SIGAU</title><link rel="stylesheet" href="<?= e(url('assets/css/sigau-figma-ui.css')) ?>"></head>
<body><div class="login-split">
  <section class="login-hero"<?= $bgStyle ?>>
    <div>
      <a class="brand-link" href="<?= e(url('index.php')) ?>"><span class="brand-box">S</span><span>SIGAU</span></a>
    </div>
    <div>
      <h1>Tu vida universitaria comienza aquí</h1>
      <p>Crea tu acceso estudiantil para explorar la experiencia académica de SIGAU.</p>
    </div>
    <small style="color:rgba(255,255,255,0.75)">Universidad de Panamá · Facultad de Ingeniería de Sistemas Computacionales</small>
  </section>

  <main class="login-pane">
    <div class="login-box" style="max-width:460px;">
      <div class="auth-tabs">
        <a class="auth-tab" href="<?= e(url('login.php')) ?>">Iniciar sesión</a>
        <a class="auth-tab activo" href="<?= e(url('registro.php')) ?>">Crear usuario</a>
      </div>
      <h2 style="margin:0 0 4px;font-size:1.35rem;">Crear usuario</h2>
      <p class="muted" style="margin:0 0 14px">Completa tus datos para crear un acceso estudiantil</p>
      <form method="post" autocomplete="off"><?= campo_csrf() ?>
        <div class="auth-grid-2">
          <div>
            <label for="nombres">Nombres *</label>
            <input type="text" id="nombres" name="nombres" value="<?= e($v['nombres']) ?>" required>
            <?= re($err, 'nombres') ?>
          </div>
          <div>
            <label for="apellidos">Apellidos *</label>
            <input type="text" id="apellidos" name="apellidos" value="<?= e($v['apellidos']) ?>" required>
            <?= re($err, 'apellidos') ?>
          </div>
        </div>

        <div class="auth-grid-2">
          <div>
            <label for="cedula">Cédula *</label>
            <input type="text" id="cedula" name="cedula" value="<?= e($v['cedula']) ?>" placeholder="8-000-0000" required>
            <?= re($err, 'cedula') ?>
          </div>
          <div>
            <label for="telefono">Teléfono (opcional)</label>
            <input type="text" id="telefono" name="telefono" value="<?= e($v['telefono']) ?>" placeholder="6000-0000">
            <?= re($err, 'telefono') ?>
          </div>
        </div>

        <?php if ($carreras): ?>
        <div>
          <label for="id_carrera">Carrera (opcional)</label>
          <select id="id_carrera" name="id_carrera">
            <option value="">Asignar automáticamente la carrera principal…</option>
            <?php foreach ($carreras as $c): ?>
            <option value="<?= (int)$c['id_carrera'] ?>" <?= (string)$c['id_carrera'] === $v['id_carrera'] ? 'selected' : '' ?>><?= e($c['nombre']) ?></option>
            <?php endforeach; ?>
          </select>
          <?= re($err, 'id_carrera') ?>
        </div>
        <?php endif; ?>

        <div class="auth-grid-2">
          <div>
            <label for="clave">Contraseña *</label>
            <input type="password" id="clave" name="clave" required>
            <?= re($err, 'clave') ?>
          </div>
          <div>
            <label for="confirma">Confirmar contraseña *</label>
            <input type="password" id="confirma" name="confirma" required>
            <?= re($err, 'confirma') ?>
          </div>
        </div>

        <button class="btn" style="width:100%;margin-top:18px" type="submit">Crear usuario</button>
      </form>
      <div class="auth-demo-note">
        Registro estudiantil SIGAU: tu cuenta quedará activa en la base de datos y te mostraremos el correo institucional asignado automáticamente al finalizar.
      </div>
    </div>
  </main>
</div></body></html>
