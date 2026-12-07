<?php
/**
 * Configuración de conexión. Valores por defecto de WAMP (usuario root sin contraseña).
 * Si tu MySQL tiene otra clave/puerto, NO edites este archivo: crea config/config.local.php
 * (ignorado por Git) con el mismo formato y se usará en su lugar.
 */
$config = [
    'db_host'    => '127.0.0.1',
    'db_port'    => 3306,
    'db_name'    => 'compraventa_carros',
    'db_user'    => 'root',
    'db_pass'    => '',
    'db_charset' => 'utf8mb4',
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $config = array_merge($config, require $local);
}

return $config;
