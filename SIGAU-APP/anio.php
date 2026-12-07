<?php
// Pantalla para elegir el año que se desea consultar (estudiantes y docentes)
require __DIR__ . '/includes/init.php';
requiere_rol(R_EST, R_DOC);
$anios = anios_usuario();
$volver = is_string($_GET['volver'] ?? null) ? $_GET['volver'] : '';
$volverOk = ($volver !== '' && strpos($volver, BASE . '/') === 0 && preg_match('#^/[A-Za-z0-9_\-./?=&%]*$#', $volver) && strpos($volver, '//') === false);
if (isset($_GET['set'])) {
    $a = (int)$_GET['set'];
    if (in_array($a, $anios, true)) {
        $_SESSION['anio'] = $a;
        $dest = $volverOk ? preg_replace('/([?&])anio=\d+&?/', '$1', $volver) : url(inicio_rol((int)usuario()['rol']));
        $dest = rtrim((string)$dest, '?&');
        if ($dest === '' || strpos($dest, BASE . '/') !== 0 || strpos($dest, '//') !== false) {
            $dest = url(inicio_rol((int)usuario()['rol']));
        }
        header('Location: ' . $dest);
        exit;
    }
}
cabecera('¿Qué año desea consultar?', 'Matrículas, notas, pagos, horarios y demás secciones se mostrarán del año que elija. Podrá cambiarlo en cualquier momento.');
?>
<div class="card"><h2>Seleccione un año</h2><div class="acciones">
<?php foreach ($anios as $a): ?><a class="btn" style="font-size:18px;padding:0 28px;height:52px;line-height:50px" href="?set=<?= $a ?>&volver=<?= urlencode($volver) ?>"><?= $a ?></a><?php endforeach; ?>
</div></div>
<?php pie();
