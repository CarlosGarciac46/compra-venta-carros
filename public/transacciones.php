<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

const METODOS = ['efectivo' => 'Efectivo', 'transferencia' => 'Transferencia', 'credito' => 'Crédito', 'cheque' => 'Cheque'];
const ESTADOS_TX = ['pendiente' => 'Pendiente', 'completada' => 'Completada', 'cancelada' => 'Cancelada'];
// Estado del vehículo según el estado de la transacción
const ESTADO_VEH = ['pendiente' => 'reservado', 'completada' => 'vendido', 'cancelada' => 'disponible'];

$pdo = db();
$action = $_GET['action'] ?? 'list';

/* ============================ GUARDAR (C / U) ============================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'save') {
    csrf_check();
    $id = to_int(post('id_transaccion'));
    $idVeh = to_int(post('id_vehiculo')); $idComp = to_int(post('id_comprador'));
    $precio = to_decimal(post('precio_final')); $metodo = post('metodo_pago'); $estado = post('estado') ?: 'completada';
    $errores = [];

    if ($id) { // al editar no se cambia el vehículo (evita dejar inventario inconsistente)
        $st = $pdo->prepare('SELECT id_vehiculo FROM transacciones WHERE id_transaccion = ?');
        $st->execute([$id]);
        $idVeh = (int)($st->fetchColumn() ?: 0) ?: null;
    }
    if (!$idVeh) $errores[] = 'Selecciona un vehículo.';
    if (!$idComp) $errores[] = 'Selecciona un comprador.';
    if ($precio === null || $precio <= 0 || $precio > 9999999.99) $errores[] = 'El precio final debe ser un número mayor a 0.';
    if (!isset(METODOS[$metodo])) $errores[] = 'Método de pago inválido.';
    if (!isset(ESTADOS_TX[$estado])) $errores[] = 'Estado inválido.';

    if (!$errores) {
        try {
            $pdo->beginTransaction();
            // Bloquea el vehículo mientras se valida y actualiza (evita vender dos veces)
            $st = $pdo->prepare('SELECT id_vendedor, estado FROM vehiculos WHERE id_vehiculo = ? FOR UPDATE');
            $st->execute([$idVeh]);
            $veh = $st->fetch();
            if (!$veh) throw new RuntimeException('El vehículo seleccionado no existe.');

            $st = $pdo->prepare("SELECT 1 FROM usuarios WHERE id_usuario = ? AND activo = 1 AND rol IN ('comprador','ambos')");
            $st->execute([$idComp]);
            if (!$st->fetchColumn()) throw new RuntimeException('El comprador debe ser un usuario activo con rol de comprador.');
            if ((int)$veh['id_vendedor'] === $idComp) throw new RuntimeException('El comprador no puede ser el mismo vendedor del vehículo.');

            // No permitir dos transacciones vigentes (no canceladas) sobre el mismo vehículo
            $st = $pdo->prepare("SELECT COUNT(*) FROM transacciones WHERE id_vehiculo = ? AND estado <> 'cancelada' AND id_transaccion <> ?");
            $st->execute([$idVeh, $id ?? 0]);
            if ($estado !== 'cancelada' && (int)$st->fetchColumn() > 0) throw new RuntimeException('Ese vehículo ya tiene una transacción vigente.');

            if ($id) {
                $pdo->prepare('UPDATE transacciones SET id_vehiculo=?, id_comprador=?, precio_final=?, metodo_pago=?, estado=? WHERE id_transaccion=?')
                    ->execute([$idVeh, $idComp, $precio, $metodo, $estado, $id]);
                $msg = 'Transacción actualizada.';
            } else {
                if ($veh['estado'] === 'vendido') throw new RuntimeException('Ese vehículo ya fue vendido.');
                $pdo->prepare('INSERT INTO transacciones (id_vehiculo, id_comprador, precio_final, metodo_pago, estado) VALUES (?,?,?,?,?)')
                    ->execute([$idVeh, $idComp, $precio, $metodo, $estado]);
                $msg = 'Transacción #' . $pdo->lastInsertId() . ' registrada.';
            }
            // Mantiene el inventario sincronizado con la transacción
            $pdo->prepare('UPDATE vehiculos SET estado = ? WHERE id_vehiculo = ?')->execute([ESTADO_VEH[$estado], $idVeh]);
            $pdo->commit();
            flash($msg);
            redirect('transacciones.php');
        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errores[] = $ex->getMessage();
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errores[] = mensaje_pdo($ex, 'Error al guardar la transacción.');
        }
    }
    $_SESSION['old'] = $_POST; $_SESSION['errores'] = $errores;
    redirect('transacciones.php?action=form' . ($id ? '&id=' . $id : ''));
}

/* ================================ ELIMINAR =============================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'delete') {
    csrf_check();
    $id = to_int(post('id_transaccion'));
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT id_vehiculo, estado FROM transacciones WHERE id_transaccion = ? FOR UPDATE');
        $st->execute([$id ?? 0]);
        $t = $st->fetch();
        if ($t) {
            $pdo->prepare('DELETE FROM transacciones WHERE id_transaccion = ?')->execute([$id]);
            if ($t['estado'] !== 'cancelada') { // el vehículo vuelve al inventario
                $pdo->prepare("UPDATE vehiculos SET estado = 'disponible' WHERE id_vehiculo = ?")->execute([$t['id_vehiculo']]);
            }
        }
        $pdo->commit();
        flash($t ? 'Transacción eliminada (el vehículo volvió a estar disponible).' : 'La transacción no existe.', $t ? 'ok' : 'error');
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('No se pudo eliminar la transacción.', 'error');
    }
    redirect('transacciones.php');
}

/* ================================ FORMULARIO ============================= */
if ($action === 'form') {
    $id = to_int((string)($_GET['id'] ?? ''));
    $t = [];
    if ($id) {
        $st = $pdo->prepare('SELECT * FROM transacciones WHERE id_transaccion = ?'); $st->execute([$id]);
        $t = $st->fetch() ?: [];
        if (!$t) { flash('La transacción no existe.', 'error'); redirect('transacciones.php'); }
    }
    $old = $_SESSION['old'] ?? null; unset($_SESSION['old']);
    $errores = $_SESSION['errores'] ?? []; unset($_SESSION['errores']);
    if ($old) $t = array_merge($t, $old);

    // Vehículos que se pueden vender (o el que ya está en la transacción)
    $vehs = $pdo->prepare("SELECT v.id_vehiculo, v.precio, v.placa, v.estado, ma.nombre AS marca, mo.nombre AS modelo, v.anio, v.id_vendedor
                           FROM vehiculos v JOIN modelos mo ON mo.id_modelo = v.id_modelo JOIN marcas ma ON ma.id_marca = mo.id_marca
                           WHERE v.estado = 'disponible' OR v.id_vehiculo = ? ORDER BY v.id_vehiculo DESC LIMIT 500");
    $vehs->execute([(int)($t['id_vehiculo'] ?? 0)]);
    $vehs = $vehs->fetchAll();
    $comps = $pdo->query("SELECT id_usuario, nombre, apellido, cedula FROM usuarios WHERE activo = 1 AND rol IN ('comprador','ambos') ORDER BY apellido, nombre")->fetchAll();

    header_html($id ? 'Editar transacción' : 'Nueva transacción', 'transacciones');
    foreach ($errores as $er) echo '<div class="flash error">' . e($er) . '</div>';
    ?>
    <h1><?= $id ? 'Editar transacción #' . e($id) : 'Registrar compra-venta' ?></h1>
    <form method="post" action="transacciones.php" class="form">
        <?= csrf_field() ?><input type="hidden" name="do" value="save"><input type="hidden" name="id_transaccion" value="<?= e($t['id_transaccion'] ?? '') ?>">
        <?php if ($id): ?><input type="hidden" name="id_vehiculo" value="<?= e($t['id_vehiculo']) ?>"><?php endif; ?>
        <label>Vehículo * <select <?= $id ? 'disabled' : 'name="id_vehiculo"' ?> id="sel-vehiculo" required>
            <option value="">— Selecciona —</option>
            <?php foreach ($vehs as $v): ?>
                <option value="<?= $v['id_vehiculo'] ?>" data-precio="<?= e($v['precio']) ?>" <?= (string)($t['id_vehiculo'] ?? '') === (string)$v['id_vehiculo'] ? 'selected' : '' ?>>
                    #<?= $v['id_vehiculo'] ?> · <?= e($v['marca'] . ' ' . $v['modelo'] . ' ' . $v['anio'] . ' · ' . $v['placa'] . ' · ' . money($v['precio'])) ?></option>
            <?php endforeach; ?></select></label>
        <label>Comprador * <select name="id_comprador" required>
            <option value="">— Selecciona —</option>
            <?php foreach ($comps as $c): ?>
                <option value="<?= $c['id_usuario'] ?>" <?= (string)($t['id_comprador'] ?? '') === (string)$c['id_usuario'] ? 'selected' : '' ?>>
                    <?= e($c['apellido'] . ' ' . $c['nombre'] . ' · ' . $c['cedula']) ?></option>
            <?php endforeach; ?></select></label>
        <div class="row3">
            <label>Precio final (USD) * <input type="number" id="precio-final" name="precio_final" required min="1" max="9999999.99" step="0.01" value="<?= e($t['precio_final'] ?? '') ?>"></label>
            <label>Método de pago * <select name="metodo_pago" required>
                <?php foreach (METODOS as $k => $x): ?><option value="<?= $k ?>" <?= ($t['metodo_pago'] ?? '') === $k ? 'selected' : '' ?>><?= $x ?></option><?php endforeach; ?></select></label>
            <label>Estado * <select name="estado" required>
                <?php foreach (ESTADOS_TX as $k => $x): ?><option value="<?= $k ?>" <?= ($t['estado'] ?? 'completada') === $k ? 'selected' : '' ?>><?= $x ?></option><?php endforeach; ?></select></label>
        </div>
        <div class="acciones"><button class="btn" type="submit">Guardar</button><a class="btn sec" href="transacciones.php">Cancelar</a></div>
    </form>
    <?php
    footer_html();
    exit;
}

/* ================================== LISTADO ============================== */
$estado = (string)($_GET['estado'] ?? '');
$pagina = max(1, (int)($_GET['p'] ?? 1));
$por = 15;
$w = ''; $args = [];
if (isset(ESTADOS_TX[$estado])) { $w = 'WHERE t.estado = ?'; $args[] = $estado; }
$st = $pdo->prepare("SELECT COUNT(*) FROM transacciones t $w"); $st->execute($args); $total = (int)$st->fetchColumn();
$offset = ($pagina - 1) * $por;
$st = $pdo->prepare("SELECT t.*, ma.nombre AS marca, mo.nombre AS modelo, v.placa, v.anio,
        CONCAT(c.nombre, ' ', c.apellido) AS comprador, CONCAT(s.nombre, ' ', s.apellido) AS vendedor
        FROM transacciones t JOIN vehiculos v ON v.id_vehiculo = t.id_vehiculo
        JOIN modelos mo ON mo.id_modelo = v.id_modelo JOIN marcas ma ON ma.id_marca = mo.id_marca
        JOIN usuarios c ON c.id_usuario = t.id_comprador JOIN usuarios s ON s.id_usuario = v.id_vendedor
        $w ORDER BY t.fecha_transaccion DESC, t.id_transaccion DESC LIMIT $por OFFSET $offset");
$st->execute($args); $rows = $st->fetchAll();

header_html('Transacciones', 'transacciones');
?>
<div class="titulo"><h1>Transacciones <small>(<?= number_format($total) ?>)</small></h1><a class="btn" href="transacciones.php?action=form">+ Registrar compra-venta</a></div>
<form method="get" class="filtros">
    <select name="estado"><option value="">Todos los estados</option>
        <?php foreach (ESTADOS_TX as $k => $x): ?><option value="<?= $k ?>" <?= $estado === $k ? 'selected' : '' ?>><?= $x ?></option><?php endforeach; ?></select>
    <button class="btn" type="submit">Filtrar</button><a class="btn sec" href="transacciones.php">Limpiar</a>
</form>
<div class="tabla-wrap"><table>
    <thead><tr><th>ID</th><th>Fecha</th><th>Vehículo</th><th>Vendedor</th><th>Comprador</th><th>Precio final</th><th>Pago</th><th>Estado</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
        <tr>
            <td><?= $r['id_transaccion'] ?></td><td><?= e(substr($r['fecha_transaccion'], 0, 10)) ?></td>
            <td><?= e($r['marca'] . ' ' . $r['modelo'] . ' ' . $r['anio']) ?> <small>(<?= e($r['placa']) ?>)</small></td>
            <td><?= e($r['vendedor']) ?></td><td><?= e($r['comprador']) ?></td><td><?= money($r['precio_final']) ?></td>
            <td><?= e(METODOS[$r['metodo_pago']]) ?></td>
            <td><span class="tag <?= ['pendiente' => 'reservado', 'completada' => 'disponible', 'cancelada' => 'vendido'][$r['estado']] ?>"><?= e(ESTADOS_TX[$r['estado']]) ?></span></td>
            <td class="acciones">
                <a class="btn sm" href="transacciones.php?action=form&id=<?= $r['id_transaccion'] ?>">Editar</a>
                <form method="post" onsubmit="return confirm('¿Eliminar esta transacción?')"><?= csrf_field() ?>
                    <input type="hidden" name="do" value="delete"><input type="hidden" name="id_transaccion" value="<?= $r['id_transaccion'] ?>">
                    <button class="btn sm peligro" type="submit">Eliminar</button></form>
            </td>
        </tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="9" class="vacio">Sin transacciones.</td></tr><?php endif; ?>
    </tbody></table></div>
<?= paginacion($total, $pagina, $por, array_filter(['estado' => $estado], fn($x) => $x !== '')) ?>
<?php footer_html();
