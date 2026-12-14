<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

const TRANSMISIONES = ['manual' => 'Manual', 'automatica' => 'Automática'];
const COMBUSTIBLES  = ['gasolina' => 'Gasolina', 'diesel' => 'Diésel', 'hibrido' => 'Híbrido', 'electrico' => 'Eléctrico'];
const ESTADOS       = ['disponible' => 'Disponible', 'reservado' => 'Reservado', 'vendido' => 'Vendido'];

$pdo = db();
$action = $_GET['action'] ?? 'list';

/* ============================ GUARDAR (C / U) ============================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'save') {
    csrf_check();
    $id = to_int(post('id_vehiculo'));
    $errores = [];

    $idVend = to_int(post('id_vendedor'));
    $idMod  = to_int(post('id_modelo'));
    $placa  = strtoupper(post('placa'));
    $anio   = to_int(post('anio'));
    $precio = to_decimal(post('precio'));
    $km     = to_int(post('kilometraje'));
    $color  = post('color');
    $trans  = post('transmision');
    $comb   = post('combustible');
    $estado = post('estado') ?: 'disponible';
    $ciudad = post('ciudad');
    $desc   = post('descripcion');
    $foto   = post('foto_url');

    // Vendedor: debe existir, estar activo y poder vender
    $st = $pdo->prepare("SELECT 1 FROM usuarios WHERE id_usuario = ? AND activo = 1 AND rol IN ('vendedor','ambos')");
    $st->execute([$idVend ?? 0]);
    if (!$st->fetchColumn()) $errores[] = 'Selecciona un vendedor activo válido.';

    $st = $pdo->prepare('SELECT tipo FROM modelos WHERE id_modelo = ?');
    $st->execute([$idMod ?? 0]);
    $tipoModelo = $st->fetchColumn();
    if (!$tipoModelo) $errores[] = 'Selecciona una marca y un modelo válidos.';

    if (!preg_match('/^[A-Z]{3}-[0-9]{3,4}$/', $placa)) $errores[] = 'La placa debe tener el formato ABC-1234.';
    if ($anio === null || $anio < 1980 || $anio > (int)date('Y') + 1) $errores[] = 'El año debe estar entre 1980 y ' . ((int)date('Y') + 1) . '.';
    if ($precio === null || $precio <= 0 || $precio > 9999999.99) $errores[] = 'El precio debe ser un número mayor a 0 (máx. 9,999,999.99).';
    if ($km === null || $km > 2000000) $errores[] = 'El kilometraje debe ser un entero entre 0 y 2,000,000.';
    if ($color === '' || mb_strlen($color) > 30) $errores[] = 'El color es obligatorio (máx. 30 caracteres).';
    if (!isset(TRANSMISIONES[$trans])) $errores[] = 'Transmisión inválida.';
    if (!isset(COMBUSTIBLES[$comb])) $errores[] = 'Combustible inválido.';
    if (!isset(ESTADOS[$estado])) $errores[] = 'Estado inválido.';
    if ($ciudad === '' || mb_strlen($ciudad) > 60) $errores[] = 'La ciudad es obligatoria (máx. 60 caracteres).';
    if (mb_strlen($desc) > 1000) $errores[] = 'La descripción no puede superar 1000 caracteres.';
    $fotoAuto = ($foto === '' || str_starts_with($foto, 'auto.php?'));
    if (!$fotoAuto && (!filter_var($foto, FILTER_VALIDATE_URL) || mb_strlen($foto) > 255)) $errores[] = 'La URL de la foto no es válida.';

    if ($errores) {
        $_SESSION['old'] = $_POST;
        $_SESSION['errores'] = $errores;
        redirect('vehiculos.php?action=form' . ($id ? '&id=' . $id : ''));
    }

    try {
        $pdo->beginTransaction();
        if ($id) {
            $pdo->prepare('UPDATE vehiculos SET id_vendedor=?, id_modelo=?, placa=?, anio=?, precio=?, kilometraje=?, color=?,
                           transmision=?, combustible=?, estado=?, ciudad=?, descripcion=? WHERE id_vehiculo=?')
                ->execute([$idVend, $idMod, $placa, $anio, $precio, $km, $color, $trans, $comb, $estado, $ciudad, $desc ?: null, $id]);
            $msg = 'Vehículo actualizado correctamente.';
        } else {
            $pdo->prepare('INSERT INTO vehiculos (id_vendedor, id_modelo, placa, anio, precio, kilometraje, color, transmision,
                           combustible, estado, ciudad, descripcion) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$idVend, $idMod, $placa, $anio, $precio, $km, $color, $trans, $comb, $estado, $ciudad, $desc ?: null]);
            $id = (int)$pdo->lastInsertId();
            $msg = "Vehículo #$id publicado correctamente.";
        }
        if (!$fotoAuto) {
            // Foto principal con URL propia: se reemplaza la principal existente
            $pdo->prepare('DELETE FROM fotos_vehiculo WHERE id_vehiculo = ? AND es_principal = 1')->execute([$id]);
            $pdo->prepare('INSERT INTO fotos_vehiculo (id_vehiculo, url, es_principal) VALUES (?, ?, 1)')->execute([$id, $foto]);
        } else {
            // Sin URL propia: las imágenes automáticas (auto.php) se ajustan al tipo y color actuales,
            // y si el vehículo no tiene ninguna foto se le crea la principal.
            $st = $pdo->prepare('SELECT id_foto, es_principal, url FROM fotos_vehiculo WHERE id_vehiculo = ?');
            $st->execute([$id]);
            $existentes = $st->fetchAll();
            foreach ($existentes as $f) {
                if (str_starts_with($f['url'], 'auto.php?')) {
                    $vista = (int)$f['es_principal'] === 1 ? 1 : 2 + ((int)$f['id_foto'] % 2);
                    $pdo->prepare('UPDATE fotos_vehiculo SET url = ? WHERE id_foto = ?')->execute([auto_url((string)$tipoModelo, $color, $vista), $f['id_foto']]);
                }
            }
            if (!$existentes) {
                $pdo->prepare('INSERT INTO fotos_vehiculo (id_vehiculo, url, es_principal) VALUES (?, ?, 1)')->execute([$id, auto_url((string)$tipoModelo, $color, 1)]);
            }
        }
        $pdo->commit();
        flash($msg);
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash(mensaje_pdo($ex, 'Error al guardar el vehículo.'), 'error');
        $_SESSION['old'] = $_POST;
        redirect('vehiculos.php?action=form' . ($id ? '&id=' . $id : ''));
    }
    redirect('vehiculos.php');
}

/* ================================ ELIMINAR =============================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'delete') {
    csrf_check();
    $id = to_int(post('id_vehiculo'));
    try {
        $st = $pdo->prepare('DELETE FROM vehiculos WHERE id_vehiculo = ?');
        $st->execute([$id ?? 0]);
        flash($st->rowCount() ? 'Vehículo eliminado.' : 'El vehículo no existe.', $st->rowCount() ? 'ok' : 'error');
    } catch (PDOException $ex) {
        flash('No se puede eliminar: el vehículo tiene transacciones asociadas. Márcalo como "vendido" en su lugar.', 'error');
    }
    redirect('vehiculos.php');
}

/* ================================ FORMULARIO ============================= */
if ($action === 'form') {
    $id = to_int((string)($_GET['id'] ?? ''));
    $v = [];
    if ($id) {
        $st = $pdo->prepare('SELECT v.*, mo.id_marca, (SELECT url FROM fotos_vehiculo f WHERE f.id_vehiculo = v.id_vehiculo
                             ORDER BY es_principal DESC, id_foto LIMIT 1) AS foto_url
                             FROM vehiculos v JOIN modelos mo ON mo.id_modelo = v.id_modelo WHERE v.id_vehiculo = ?');
        $st->execute([$id]);
        $v = $st->fetch() ?: [];
        if (!$v) { flash('El vehículo no existe.', 'error'); redirect('vehiculos.php'); }
    }
    $old = $_SESSION['old'] ?? null; unset($_SESSION['old']);
    $errores = $_SESSION['errores'] ?? []; unset($_SESSION['errores']);
    if ($old) {
        $v = array_merge($v, $old);
        $v['id_marca'] = $pdo->query('SELECT id_marca FROM modelos WHERE id_modelo = ' . (int)($old['id_modelo'] ?? 0))->fetchColumn() ?: '';
    }

    $marcas   = $pdo->query('SELECT id_marca, nombre FROM marcas ORDER BY nombre')->fetchAll();
    $modelos  = $pdo->query('SELECT id_modelo, id_marca, nombre FROM modelos ORDER BY nombre')->fetchAll();
    $vendedores = $pdo->query("SELECT id_usuario, nombre, apellido, cedula FROM usuarios WHERE activo = 1 AND rol IN ('vendedor','ambos')
                               ORDER BY apellido, nombre")->fetchAll();

    header_html($id ? 'Editar vehículo' : 'Publicar vehículo', 'vehiculos');
    foreach ($errores as $er) echo '<div class="flash error">' . e($er) . '</div>';
    ?>
    <h1><?= $id ? 'Editar vehículo #' . e($id) : 'Publicar vehículo' ?></h1>
    <form method="post" action="vehiculos.php" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="save">
        <input type="hidden" name="id_vehiculo" value="<?= e($v['id_vehiculo'] ?? '') ?>">

        <label>Vendedor *
            <select name="id_vendedor" required>
                <option value="">— Selecciona —</option>
                <?php foreach ($vendedores as $u): ?>
                    <option value="<?= $u['id_usuario'] ?>" <?= (string)($v['id_vendedor'] ?? '') === (string)$u['id_usuario'] ? 'selected' : '' ?>>
                        <?= e($u['apellido'] . ' ' . $u['nombre'] . ' · ' . $u['cedula']) ?></option>
                <?php endforeach; ?>
            </select></label>

        <div class="row2">
            <label>Marca *
                <select id="sel-marca" required>
                    <option value="">— Selecciona —</option>
                    <?php foreach ($marcas as $m): ?>
                        <option value="<?= $m['id_marca'] ?>" <?= (string)($v['id_marca'] ?? '') === (string)$m['id_marca'] ? 'selected' : '' ?>><?= e($m['nombre']) ?></option>
                    <?php endforeach; ?></select></label>
            <label>Modelo *
                <select name="id_modelo" id="sel-modelo" required>
                    <option value="">— Selecciona marca primero —</option>
                    <?php foreach ($modelos as $mo): ?>
                        <option value="<?= $mo['id_modelo'] ?>" data-marca="<?= $mo['id_marca'] ?>" <?= (string)($v['id_modelo'] ?? '') === (string)$mo['id_modelo'] ? 'selected' : '' ?>><?= e($mo['nombre']) ?></option>
                    <?php endforeach; ?></select></label>
        </div>

        <div class="row3">
            <label>Placa * <input name="placa" required maxlength="8" pattern="[A-Za-z]{3}-[0-9]{3,4}" placeholder="MAB-1234" style="text-transform:uppercase" value="<?= e($v['placa'] ?? '') ?>"></label>
            <label>Año * <input type="number" name="anio" required min="1980" max="<?= (int)date('Y') + 1 ?>" value="<?= e($v['anio'] ?? '') ?>"></label>
            <label>Kilometraje * <input type="number" name="kilometraje" required min="0" max="2000000" step="1" value="<?= e($v['kilometraje'] ?? '0') ?>"></label>
        </div>

        <div class="row3">
            <label>Precio (USD) * <input type="number" name="precio" required min="1" max="9999999.99" step="0.01" value="<?= e($v['precio'] ?? '') ?>"></label>
            <label>Color * <input name="color" required maxlength="30" value="<?= e($v['color'] ?? '') ?>"></label>
            <label>Ciudad * <input name="ciudad" required maxlength="60" value="<?= e($v['ciudad'] ?? '') ?>"></label>
        </div>

        <div class="row3">
            <label>Transmisión *
                <select name="transmision" required>
                    <?php foreach (TRANSMISIONES as $k => $t): ?><option value="<?= $k ?>" <?= ($v['transmision'] ?? '') === $k ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?>
                </select></label>
            <label>Combustible *
                <select name="combustible" required>
                    <?php foreach (COMBUSTIBLES as $k => $t): ?><option value="<?= $k ?>" <?= ($v['combustible'] ?? '') === $k ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?>
                </select></label>
            <label>Estado *
                <select name="estado" required>
                    <?php foreach (ESTADOS as $k => $t): ?><option value="<?= $k ?>" <?= ($v['estado'] ?? 'disponible') === $k ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?>
                </select></label>
        </div>

        <?php $fotoForm = (string)($v['foto_url'] ?? ''); if (str_starts_with($fotoForm, 'auto.php?')) $fotoForm = ''; ?>
        <label>URL de la foto principal (opcional) <input type="url" name="foto_url" maxlength="255" placeholder="https://… (vacío = imagen automática según tipo y color)" value="<?= e($fotoForm) ?>"></label>
        <label>Descripción <textarea name="descripcion" maxlength="1000" rows="4"><?= e($v['descripcion'] ?? '') ?></textarea></label>

        <div class="acciones">
            <button class="btn" type="submit">Guardar</button>
            <a class="btn sec" href="vehiculos.php">Cancelar</a>
        </div>
    </form>
    <?php
    footer_html();
    exit;
}

/* ============================ SUGERENCIAS (JSON) ========================= */
if ($action === 'sugerir') {
    $q = trim((string)($_GET['q'] ?? ''));
    $sug = [];
    if ($q !== '') {
        $like = addcslashes($q, '%_\\') . '%';
        $st = $pdo->prepare('SELECT ma.nombre texto, COUNT(*) n FROM vehiculos v JOIN modelos mo ON mo.id_modelo = v.id_modelo
                             JOIN marcas ma ON ma.id_marca = mo.id_marca WHERE ma.nombre LIKE ? GROUP BY ma.id_marca ORDER BY ma.nombre LIMIT 4');
        $st->execute([$like]);
        foreach ($st->fetchAll() as $r) $sug[] = ['texto' => $r['texto'], 'n' => (int)$r['n'], 'tipo' => 'Marca'];
        $st = $pdo->prepare('SELECT CONCAT(ma.nombre, " ", mo.nombre) texto, COUNT(*) n FROM vehiculos v JOIN modelos mo ON mo.id_modelo = v.id_modelo
                             JOIN marcas ma ON ma.id_marca = mo.id_marca
                             WHERE mo.nombre LIKE ? OR CONCAT(ma.nombre, " ", mo.nombre) LIKE ? GROUP BY mo.id_modelo ORDER BY n DESC, texto LIMIT 8');
        $st->execute([$like, $like]);
        foreach ($st->fetchAll() as $r) $sug[] = ['texto' => $r['texto'], 'n' => (int)$r['n'], 'tipo' => 'Modelo'];
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($sug, JSON_UNESCAPED_UNICODE);
    exit;
}

/* ================================== LISTADO ============================== */
$q       = trim((string)($_GET['q'] ?? ''));
$marca   = to_int((string)($_GET['marca'] ?? ''));
$pmin    = to_decimal((string)($_GET['pmin'] ?? ''));
$pmax    = to_decimal((string)($_GET['pmax'] ?? ''));
$estado  = (string)($_GET['estado'] ?? '');
$pagina  = max(1, (int)($_GET['p'] ?? 1));
$por     = 12;

$where = []; $args = [];
if ($q !== '') {
    // Búsqueda por inicial: marca, modelo, "marca modelo" o placa que EMPIECEN con lo escrito
    // (con "R" salen Renault, Rio, RAV4, Ranger...). El color solo se busca desde 3 letras.
    $like = addcslashes($q, '%_\\') . '%';
    $cond = 'ma.nombre LIKE ? OR mo.nombre LIKE ? OR CONCAT(ma.nombre, " ", mo.nombre) LIKE ? OR v.placa LIKE ?';
    array_push($args, $like, $like, $like, $like);
    if (mb_strlen($q) >= 3) { $cond .= ' OR v.color LIKE ?'; $args[] = $like; }
    $where[] = "($cond)";
}
if ($marca)    { $where[] = 'ma.id_marca = ?'; $args[] = $marca; }
if ($pmin !== null) { $where[] = 'v.precio >= ?'; $args[] = $pmin; }
if ($pmax !== null) { $where[] = 'v.precio <= ?'; $args[] = $pmax; }
if (isset(ESTADOS[$estado])) { $where[] = 'v.estado = ?'; $args[] = $estado; }
$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$from = "FROM vehiculos v JOIN modelos mo ON mo.id_modelo = v.id_modelo JOIN marcas ma ON ma.id_marca = mo.id_marca
         JOIN usuarios u ON u.id_usuario = v.id_vendedor $w";

$st = $pdo->prepare("SELECT COUNT(*) $from"); $st->execute($args);
$total = (int)$st->fetchColumn();
$offset = ($pagina - 1) * $por;
$st = $pdo->prepare("SELECT v.*, ma.nombre AS marca, mo.nombre AS modelo, mo.tipo AS tipo, CONCAT(u.nombre, ' ', u.apellido) AS vendedor,
        (SELECT url FROM fotos_vehiculo f WHERE f.id_vehiculo = v.id_vehiculo ORDER BY es_principal DESC, id_foto LIMIT 1) AS foto
        $from ORDER BY v.id_vehiculo DESC LIMIT $por OFFSET $offset");
$st->execute($args);
$rows = $st->fetchAll();
$marcas = $pdo->query('SELECT id_marca, nombre FROM marcas ORDER BY nombre')->fetchAll();

header_html('Vehículos', 'vehiculos');
?>
<div class="titulo"><h1>Vehículos <small id="total">(<?= number_format($total) ?>)</small></h1>
    <a class="btn" href="vehiculos.php?action=form">+ Publicar vehículo</a></div>

<form method="get" class="filtros">
    <div class="buscador">
        <input name="q" id="q" placeholder="Escribe una letra: R, T, C…  (marca, modelo o placa)" value="<?= e($q) ?>" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="sugerencias">
        <ul id="sugerencias" class="sugerencias" role="listbox" hidden></ul>
    </div>
    <select name="marca"><option value="">Todas las marcas</option>
        <?php foreach ($marcas as $m): ?><option value="<?= $m['id_marca'] ?>" <?= $marca === (int)$m['id_marca'] ? 'selected' : '' ?>><?= e($m['nombre']) ?></option><?php endforeach; ?></select>
    <input type="number" name="pmin" min="0" step="100" placeholder="Precio mín." value="<?= e($_GET['pmin'] ?? '') ?>">
    <input type="number" name="pmax" min="0" step="100" placeholder="Precio máx." value="<?= e($_GET['pmax'] ?? '') ?>">
    <select name="estado"><option value="">Todos los estados</option>
        <?php foreach (ESTADOS as $k => $t): ?><option value="<?= $k ?>" <?= $estado === $k ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select>
    <button class="btn" type="submit">Buscar</button>
    <a class="btn sec" href="vehiculos.php">Limpiar</a>
</form>

<div id="resultados">
<div class="grid">
<?php foreach ($rows as $r): $auto = auto_url($r['tipo'], $r['color'], 1); ?>
    <article class="card">
        <div class="foto"><img src="<?= e($r['foto'] ?: $auto) ?>" alt="<?= e($r['marca'] . ' ' . $r['modelo'] . ' ' . $r['anio']) ?>" loading="lazy"
            onerror="this.onerror=null;this.src='<?= e($auto) ?>'"><span class="tag <?= e($r['estado']) ?>"><?= e(ESTADOS[$r['estado']]) ?></span></div>
        <div class="cuerpo">
            <h3><?= e($r['marca'] . ' ' . $r['modelo']) ?> <small><?= e($r['anio']) ?></small></h3>
            <p class="precio"><?= money($r['precio']) ?></p>
            <p class="meta"><?= number_format((int)$r['kilometraje']) ?> km · <?= e(TRANSMISIONES[$r['transmision']]) ?> · <?= e(COMBUSTIBLES[$r['combustible']]) ?></p>
            <p class="meta"><?= e($r['placa']) ?> · <?= e($r['ciudad']) ?> · <?= e($r['color']) ?></p>
            <p class="meta">Vendedor: <?= e($r['vendedor']) ?></p>
            <div class="acciones">
                <a class="btn sm" href="vehiculos.php?action=form&id=<?= $r['id_vehiculo'] ?>">Editar</a>
                <form method="post" onsubmit="return confirm('¿Eliminar este vehículo?')">
                    <?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id_vehiculo" value="<?= $r['id_vehiculo'] ?>">
                    <button class="btn sm peligro" type="submit">Eliminar</button></form>
            </div>
        </div>
    </article>
<?php endforeach; if (!$rows): ?><p class="vacio">No se encontraron vehículos con esos filtros.</p><?php endif; ?>
</div>
<?= paginacion($total, $pagina, $por, array_filter(['q' => $q, 'marca' => $marca, 'pmin' => $_GET['pmin'] ?? '', 'pmax' => $_GET['pmax'] ?? '', 'estado' => $estado], fn($x) => $x !== '' && $x !== null)) ?>
</div>
<?php footer_html();
