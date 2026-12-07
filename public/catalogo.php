<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

const TIPOS = ['sedan' => 'Sedán', 'hatchback' => 'Hatchback', 'suv' => 'SUV', 'pickup' => 'Pickup', 'van' => 'Van'];
$pdo = db();

/* Acciones POST: alta/baja de marcas y modelos */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = post('do');
    try {
        if ($do === 'add_marca') {
            $n = post('nombre'); $p = post('pais_origen');
            if ($n === '' || mb_strlen($n) > 40 || $p === '' || mb_strlen($p) > 40) throw new RuntimeException('Nombre y país de origen son obligatorios (máx. 40 caracteres).');
            $pdo->prepare('INSERT INTO marcas (nombre, pais_origen) VALUES (?, ?)')->execute([$n, $p]);
            flash('Marca agregada.');
        } elseif ($do === 'add_modelo') {
            $m = to_int(post('id_marca')); $n = post('nombre'); $t = post('tipo');
            if (!$m || $n === '' || mb_strlen($n) > 50 || !isset(TIPOS[$t])) throw new RuntimeException('Completa marca, nombre y tipo del modelo.');
            $pdo->prepare('INSERT INTO modelos (id_marca, nombre, tipo) VALUES (?, ?, ?)')->execute([$m, $n, $t]);
            flash('Modelo agregado.');
        } elseif ($do === 'del_marca') {
            $pdo->prepare('DELETE FROM marcas WHERE id_marca = ?')->execute([to_int(post('id')) ?? 0]);
            flash('Marca eliminada.');
        } elseif ($do === 'del_modelo') {
            $pdo->prepare('DELETE FROM modelos WHERE id_modelo = ?')->execute([to_int(post('id')) ?? 0]);
            flash('Modelo eliminado.');
        }
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'error');
    } catch (PDOException $ex) {
        flash(mensaje_pdo($ex), 'error');
    }
    redirect('catalogo.php');
}

$marcas = $pdo->query('SELECT ma.*, (SELECT COUNT(*) FROM modelos mo WHERE mo.id_marca = ma.id_marca) AS n_modelos FROM marcas ma ORDER BY nombre')->fetchAll();
$modelos = $pdo->query('SELECT mo.*, ma.nombre AS marca, (SELECT COUNT(*) FROM vehiculos v WHERE v.id_modelo = mo.id_modelo) AS n_veh
                        FROM modelos mo JOIN marcas ma ON ma.id_marca = mo.id_marca ORDER BY ma.nombre, mo.nombre')->fetchAll();

header_html('Marcas y modelos', 'catalogo');
?>
<h1>Marcas y modelos</h1>
<div class="dos-col">
    <section>
        <h2>Marcas (<?= count($marcas) ?>)</h2>
        <form method="post" class="filtros"><?= csrf_field() ?><input type="hidden" name="do" value="add_marca">
            <input name="nombre" placeholder="Marca" required maxlength="40"><input name="pais_origen" placeholder="País de origen" required maxlength="40">
            <button class="btn" type="submit">Agregar</button></form>
        <div class="tabla-wrap"><table><thead><tr><th>Marca</th><th>País</th><th>Modelos</th><th></th></tr></thead><tbody>
        <?php foreach ($marcas as $m): ?><tr><td><?= e($m['nombre']) ?></td><td><?= e($m['pais_origen']) ?></td><td><?= $m['n_modelos'] ?></td>
            <td class="acciones"><form method="post" onsubmit="return confirm('¿Eliminar marca?')"><?= csrf_field() ?><input type="hidden" name="do" value="del_marca"><input type="hidden" name="id" value="<?= $m['id_marca'] ?>"><button class="btn sm peligro">Eliminar</button></form></td></tr>
        <?php endforeach; ?></tbody></table></div>
    </section>
    <section>
        <h2>Modelos (<?= count($modelos) ?>)</h2>
        <form method="post" class="filtros"><?= csrf_field() ?><input type="hidden" name="do" value="add_modelo">
            <select name="id_marca" required><option value="">Marca</option><?php foreach ($marcas as $m): ?><option value="<?= $m['id_marca'] ?>"><?= e($m['nombre']) ?></option><?php endforeach; ?></select>
            <input name="nombre" placeholder="Modelo" required maxlength="50">
            <select name="tipo" required><?php foreach (TIPOS as $k => $t): ?><option value="<?= $k ?>"><?= $t ?></option><?php endforeach; ?></select>
            <button class="btn" type="submit">Agregar</button></form>
        <div class="tabla-wrap"><table><thead><tr><th>Marca</th><th>Modelo</th><th>Tipo</th><th>Veh.</th><th></th></tr></thead><tbody>
        <?php foreach ($modelos as $m): ?><tr><td><?= e($m['marca']) ?></td><td><?= e($m['nombre']) ?></td><td><?= e(TIPOS[$m['tipo']]) ?></td><td><?= $m['n_veh'] ?></td>
            <td class="acciones"><form method="post" onsubmit="return confirm('¿Eliminar modelo?')"><?= csrf_field() ?><input type="hidden" name="do" value="del_modelo"><input type="hidden" name="id" value="<?= $m['id_modelo'] ?>"><button class="btn sm peligro">Eliminar</button></form></td></tr>
        <?php endforeach; ?></tbody></table></div>
    </section>
</div>
<?php footer_html();
