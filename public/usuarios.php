<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

const ROLES = ['comprador' => 'Comprador', 'vendedor' => 'Vendedor', 'ambos' => 'Comprador y vendedor'];

$pdo = db();
$action = $_GET['action'] ?? 'list';

/* ============================ GUARDAR (C / U) ============================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'save') {
    csrf_check();
    $id = to_int(post('id_usuario'));
    $nombre = post('nombre'); $apellido = post('apellido'); $cedula = post('cedula');
    $email = strtolower(post('email')); $tel = post('telefono'); $ciudad = post('ciudad');
    $rol = post('rol'); $activo = isset($_POST['activo']) ? 1 : 0;
    $errores = [];

    if ($nombre === '' || mb_strlen($nombre) > 60) $errores[] = 'El nombre es obligatorio (máx. 60 caracteres).';
    if ($apellido === '' || mb_strlen($apellido) > 60) $errores[] = 'El apellido es obligatorio (máx. 60 caracteres).';
    if (!preg_match('/^[\p{L}\s\'.-]+$/u', $nombre . ' ' . $apellido)) $errores[] = 'Nombre y apellido solo pueden contener letras.';
    if (!preg_match('/^[0-9]{10}$/', $cedula)) $errores[] = 'La cédula debe tener exactamente 10 dígitos.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) $errores[] = 'El correo electrónico no es válido.';
    if (!preg_match('/^09[0-9]{8}$/', $tel)) $errores[] = 'El teléfono debe tener 10 dígitos y empezar con 09.';
    if ($ciudad === '' || mb_strlen($ciudad) > 60) $errores[] = 'La ciudad es obligatoria.';
    if (!isset(ROLES[$rol])) $errores[] = 'Rol inválido.';

    if ($errores) {
        $_SESSION['old'] = $_POST; $_SESSION['errores'] = $errores;
        redirect('usuarios.php?action=form' . ($id ? '&id=' . $id : ''));
    }
    try {
        if ($id) {
            $pdo->prepare('UPDATE usuarios SET nombre=?, apellido=?, cedula=?, email=?, telefono=?, ciudad=?, rol=?, activo=? WHERE id_usuario=?')
                ->execute([$nombre, $apellido, $cedula, $email, $tel, $ciudad, $rol, $activo, $id]);
            flash('Usuario actualizado correctamente.');
        } else {
            $pdo->prepare('INSERT INTO usuarios (nombre, apellido, cedula, email, telefono, ciudad, rol, activo) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$nombre, $apellido, $cedula, $email, $tel, $ciudad, $rol, $activo]);
            flash('Usuario #' . $pdo->lastInsertId() . ' registrado correctamente.');
        }
    } catch (PDOException $ex) {
        flash(mensaje_pdo($ex, 'Error al guardar el usuario.'), 'error');
        $_SESSION['old'] = $_POST;
        redirect('usuarios.php?action=form' . ($id ? '&id=' . $id : ''));
    }
    redirect('usuarios.php');
}

/* ================================ ELIMINAR =============================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'delete') {
    csrf_check();
    $id = to_int(post('id_usuario'));
    try {
        $st = $pdo->prepare('DELETE FROM usuarios WHERE id_usuario = ?');
        $st->execute([$id ?? 0]);
        flash($st->rowCount() ? 'Usuario eliminado.' : 'El usuario no existe.', $st->rowCount() ? 'ok' : 'error');
    } catch (PDOException $ex) {
        flash('No se puede eliminar: el usuario tiene vehículos o transacciones asociadas. Puedes desactivarlo desde "Editar".', 'error');
    }
    redirect('usuarios.php');
}

/* ================================ FORMULARIO ============================= */
if ($action === 'form') {
    $id = to_int((string)($_GET['id'] ?? ''));
    $u = [];
    if ($id) {
        $st = $pdo->prepare('SELECT * FROM usuarios WHERE id_usuario = ?'); $st->execute([$id]);
        $u = $st->fetch() ?: [];
        if (!$u) { flash('El usuario no existe.', 'error'); redirect('usuarios.php'); }
    }
    $old = $_SESSION['old'] ?? null; unset($_SESSION['old']);
    $errores = $_SESSION['errores'] ?? []; unset($_SESSION['errores']);
    if ($old) { $u = array_merge($u, $old); $u['activo'] = isset($old['activo']) ? 1 : 0; }

    header_html($id ? 'Editar usuario' : 'Registrar usuario', 'usuarios');
    foreach ($errores as $er) echo '<div class="flash error">' . e($er) . '</div>';
    ?>
    <h1><?= $id ? 'Editar usuario #' . e($id) : 'Registrar usuario' ?></h1>
    <form method="post" action="usuarios.php" class="form">
        <?= csrf_field() ?><input type="hidden" name="do" value="save"><input type="hidden" name="id_usuario" value="<?= e($u['id_usuario'] ?? '') ?>">
        <div class="row2">
            <label>Nombre * <input name="nombre" required maxlength="60" pattern="[A-Za-zÁÉÍÓÚáéíóúÑñÜü\s'.\-]+" value="<?= e($u['nombre'] ?? '') ?>"></label>
            <label>Apellido * <input name="apellido" required maxlength="60" pattern="[A-Za-zÁÉÍÓÚáéíóúÑñÜü\s'.\-]+" value="<?= e($u['apellido'] ?? '') ?>"></label>
        </div>
        <div class="row2">
            <label>Cédula * <input name="cedula" required inputmode="numeric" pattern="[0-9]{10}" maxlength="10" placeholder="10 dígitos" value="<?= e($u['cedula'] ?? '') ?>"></label>
            <label>Teléfono * <input name="telefono" required inputmode="numeric" pattern="09[0-9]{8}" maxlength="10" placeholder="09XXXXXXXX" value="<?= e($u['telefono'] ?? '') ?>"></label>
        </div>
        <label>Correo electrónico * <input type="email" name="email" required maxlength="120" value="<?= e($u['email'] ?? '') ?>"></label>
        <div class="row2">
            <label>Ciudad * <input name="ciudad" required maxlength="60" value="<?= e($u['ciudad'] ?? '') ?>"></label>
            <label>Rol *
                <select name="rol" required>
                    <?php foreach (ROLES as $k => $t): ?><option value="<?= $k ?>" <?= ($u['rol'] ?? 'ambos') === $k ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?>
                </select></label>
        </div>
        <label class="check"><input type="checkbox" name="activo" value="1" <?= ($u['activo'] ?? 1) ? 'checked' : '' ?>> Usuario activo</label>
        <div class="acciones"><button class="btn" type="submit">Guardar</button><a class="btn sec" href="usuarios.php">Cancelar</a></div>
    </form>
    <?php
    footer_html();
    exit;
}

/* ================================== LISTADO ============================== */
$q = trim((string)($_GET['q'] ?? ''));
$rol = (string)($_GET['rol'] ?? '');
$pagina = max(1, (int)($_GET['p'] ?? 1));
$por = 15;
$where = []; $args = [];
if ($q !== '') { $where[] = '(nombre LIKE ? OR apellido LIKE ? OR cedula LIKE ? OR email LIKE ?)'; array_push($args, "%$q%", "%$q%", "%$q%", "%$q%"); }
if (isset(ROLES[$rol])) { $where[] = 'rol = ?'; $args[] = $rol; }
$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$st = $pdo->prepare("SELECT COUNT(*) FROM usuarios $w"); $st->execute($args); $total = (int)$st->fetchColumn();
$offset = ($pagina - 1) * $por;
$st = $pdo->prepare("SELECT u.*, (SELECT COUNT(*) FROM vehiculos v WHERE v.id_vendedor = u.id_usuario) AS n_vehiculos
                     FROM usuarios u $w ORDER BY id_usuario DESC LIMIT $por OFFSET $offset");
$st->execute($args); $rows = $st->fetchAll();

header_html('Usuarios', 'usuarios');
?>
<div class="titulo"><h1>Usuarios <small>(<?= number_format($total) ?>)</small></h1><a class="btn" href="usuarios.php?action=form">+ Registrar usuario</a></div>
<form method="get" class="filtros">
    <input name="q" placeholder="Buscar nombre, cédula o correo" value="<?= e($q) ?>">
    <select name="rol"><option value="">Todos los roles</option>
        <?php foreach (ROLES as $k => $t): ?><option value="<?= $k ?>" <?= $rol === $k ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select>
    <button class="btn" type="submit">Buscar</button><a class="btn sec" href="usuarios.php">Limpiar</a>
</form>
<div class="tabla-wrap"><table>
    <thead><tr><th>ID</th><th>Nombre</th><th>Cédula</th><th>Correo</th><th>Teléfono</th><th>Ciudad</th><th>Rol</th><th>Veh.</th><th>Estado</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
        <tr>
            <td><?= $r['id_usuario'] ?></td><td><?= e($r['nombre'] . ' ' . $r['apellido']) ?></td><td><?= e($r['cedula']) ?></td>
            <td><?= e($r['email']) ?></td><td><?= e($r['telefono']) ?></td><td><?= e($r['ciudad']) ?></td>
            <td><?= e(ROLES[$r['rol']]) ?></td><td><?= $r['n_vehiculos'] ?></td>
            <td><span class="tag <?= $r['activo'] ? 'disponible' : 'vendido' ?>"><?= $r['activo'] ? 'Activo' : 'Inactivo' ?></span></td>
            <td class="acciones">
                <a class="btn sm" href="usuarios.php?action=form&id=<?= $r['id_usuario'] ?>">Editar</a>
                <form method="post" onsubmit="return confirm('¿Eliminar este usuario?')"><?= csrf_field() ?>
                    <input type="hidden" name="do" value="delete"><input type="hidden" name="id_usuario" value="<?= $r['id_usuario'] ?>">
                    <button class="btn sm peligro" type="submit">Eliminar</button></form>
            </td>
        </tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="10" class="vacio">Sin resultados.</td></tr><?php endif; ?>
    </tbody></table></div>
<?= paginacion($total, $pagina, $por, array_filter(['q' => $q, 'rol' => $rol], fn($x) => $x !== '')) ?>
<?php footer_html();
