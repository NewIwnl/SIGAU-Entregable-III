<?php
require __DIR__ . '/includes/init.php';
if (usuario()) redirigir(inicio_rol((int)usuario()['rol']));
redirigir('login.php');
