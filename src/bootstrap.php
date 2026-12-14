<?php
declare(strict_types=1);

session_start();

/* ------------------------------ Conexión ------------------------------ */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = require __DIR__ . '/../config/config.php';
        $dsn = "mysql:host={$c['db_host']};port={$c['db_port']};dbname={$c['db_name']};charset={$c['db_charset']}";
        try {
            $pdo = new PDO($dsn, $c['db_user'], $c['db_pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            http_response_code(500);
            exit('<h2>No se pudo conectar a MySQL</h2><p>Verifica que WAMP esté en verde, que hayas importado '
                . '<code>database/schema.sql</code> y <code>database/seed.sql</code>, y revisa <code>config/config.php</code>.</p>'
                . '<pre>' . htmlspecialchars($e->getMessage()) . '</pre>');
        }
    }
    return $pdo;
}

/* ------------------------------ Utilidades ---------------------------- */
function e(mixed $v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function flash(?string $msg = null, string $tipo = 'ok'): ?array
{
    if ($msg !== null) {
        $_SESSION['flash'] = ['msg' => $msg, 'tipo' => $tipo];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419);
        exit('Token de seguridad inválido. Vuelve atrás y recarga la página.');
    }
}

function money(float|string $n): string
{
    return '$' . number_format((float)$n, 2, '.', ',');
}

function post(string $k): string
{
    return trim((string)($_POST[$k] ?? ''));
}

/** Convierte un valor a entero estricto o devuelve null. */
function to_int(string $v): ?int
{
    return preg_match('/^\d+$/', $v) ? (int)$v : null;
}

/** Convierte a decimal positivo (acepta coma o punto) o devuelve null. */
function to_decimal(string $v): ?float
{
    $v = str_replace(',', '.', $v);
    return preg_match('/^\d+(\.\d{1,2})?$/', $v) ? (float)$v : null;
}

/** Color sin acentos ni mayúsculas (Marrón -> marron), como lo espera public/auto.php. */
function color_slug(string $color): string
{
    return strtolower(strtr($color, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u']));
}

/** URL de la imagen generada de un carro (tipo, color y vista 0-3). Ver public/auto.php. */
function auto_url(string $tipo, string $color, int $vista = 1): string
{
    return 'auto.php?' . http_build_query(['t' => $tipo, 'c' => color_slug($color), 'v' => $vista]);
}

/** Barra de paginación simple. */
function paginacion(int $total, int $pagina, int $porPagina, array $params = []): string
{
    $paginas = (int)ceil($total / $porPagina);
    if ($paginas <= 1) {
        return '';
    }
    $html = '<nav class="paginacion">';
    $ini = max(1, $pagina - 3);
    $fin = min($paginas, $pagina + 3);
    $link = fn(int $p, string $t, string $cls = '') =>
        '<a class="' . $cls . '" href="?' . e(http_build_query($params + ['p' => $p])) . '">' . $t . '</a>';
    if ($pagina > 1) {
        $html .= $link($pagina - 1, '&laquo;');
    }
    for ($i = $ini; $i <= $fin; $i++) {
        $html .= $link($i, (string)$i, $i === $pagina ? 'activa' : '');
    }
    if ($pagina < $paginas) {
        $html .= $link($pagina + 1, '&raquo;');
    }
    return $html . '</nav>';
}

/* ------------------------------ Layout -------------------------------- */
function header_html(string $titulo, string $activo = ''): void
{
    $menu = ['index' => 'Inicio', 'vehiculos' => 'Vehículos', 'usuarios' => 'Usuarios',
             'transacciones' => 'Transacciones', 'catalogo' => 'Marcas y modelos', 'dashboard' => 'Dashboard'];
    $f = flash();
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>' . e($titulo) . ' · AutoMarket</title>'
       . '<link rel="stylesheet" href="assets/style.css"></head><body>'
       . '<header class="top"><div class="wrap"><a class="logo" href="index.php">&#128663; AutoMarket</a><nav>';
    foreach ($menu as $k => $t) {
        echo '<a href="' . $k . '.php"' . ($k === $activo ? ' class="on"' : '') . '>' . e($t) . '</a>';
    }
    echo '</nav></div></header><main class="wrap">';
    if ($f) {
        echo '<div class="flash ' . e($f['tipo']) . '">' . e($f['msg']) . '</div>';
    }
}

function footer_html(): void
{
    echo '</main><footer class="wrap pie">Proyecto Final · Minería de Datos (C3) · ULEAM Extensión El Carmen</footer>'
       . '<script src="assets/app.js"></script></body></html>';
}

/** Detecta violaciones de llave foránea / duplicados para mostrar mensajes claros. */
function mensaje_pdo(PDOException $e, string $porDefecto = 'No se pudo completar la operación.'): string
{
    $code = (int)($e->errorInfo[1] ?? 0);
    return match ($code) {
        1451 => 'No se puede eliminar: hay otros registros que dependen de este.',
        1452 => 'Referencia inválida: el registro relacionado no existe.',
        1062 => 'Ya existe un registro con ese valor único (cédula, correo o placa repetidos).',
        3819, 4025 => 'Un dato no cumple las restricciones de la base de datos.',
        default => $porDefecto,
    };
}
