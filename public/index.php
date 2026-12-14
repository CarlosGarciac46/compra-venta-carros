<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$pdo = db();

$tablas = ['usuarios' => 'Usuarios', 'marcas' => 'Marcas', 'modelos' => 'Modelos', 'vehiculos' => 'Vehículos',
           'fotos_vehiculo' => 'Fotos', 'transacciones' => 'Transacciones'];
$conteos = [];
foreach ($tablas as $t => $_) {
    $conteos[$t] = (int)$pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
}
$total = array_sum($conteos);
$porEstado = $pdo->query('SELECT estado, COUNT(*) n FROM vehiculos GROUP BY estado')->fetchAll(PDO::FETCH_KEY_PAIR);
$ventas = $pdo->query("SELECT COUNT(*) n, COALESCE(SUM(precio_final),0) total FROM transacciones WHERE estado = 'completada'")->fetch();
$ultimos = $pdo->query('SELECT v.id_vehiculo, v.anio, v.precio, ma.nombre marca, mo.nombre modelo FROM vehiculos v
                        JOIN modelos mo ON mo.id_modelo = v.id_modelo JOIN marcas ma ON ma.id_marca = mo.id_marca
                        ORDER BY v.id_vehiculo DESC LIMIT 5')->fetchAll();

header_html('Inicio', 'index');
?>
<section class="hero">
    <h1>Sistema de compra y venta de carros</h1>
    <p>Panel general conectado a MySQL. Total de registros en la base de datos: <strong data-count="<?= $total ?>"><?= number_format($total) ?></strong>.</p>
    <a class="btn" href="vehiculos.php">Ver vehículos</a>
    <img class="auto" src="auto.php?t=suv&amp;c=rojo&amp;v=0" alt="" aria-hidden="true">
    <div class="ruta"></div>
</section>

<div class="stats">
    <?php foreach ($tablas as $t => $nombre): ?>
        <div class="stat"><span data-count="<?= $conteos[$t] ?>"><?= number_format($conteos[$t]) ?></span><?= e($nombre) ?></div>
    <?php endforeach; ?>
</div>

<div class="dos-col">
    <section>
        <h2>Inventario por estado</h2>
        <div class="tabla-wrap"><table><tbody>
            <?php foreach (['disponible', 'reservado', 'vendido'] as $e): ?>
                <tr><td><span class="tag <?= $e ?>"><?= ucfirst($e) ?></span></td><td><?= number_format((int)($porEstado[$e] ?? 0)) ?></td></tr>
            <?php endforeach; ?>
        </tbody></table></div>
        <p class="meta">Ventas completadas: <strong><?= number_format((int)$ventas['n']) ?></strong> por <strong><?= money($ventas['total']) ?></strong></p>
    </section>
    <section>
        <h2>Últimos vehículos publicados</h2>
        <div class="tabla-wrap"><table><tbody>
            <?php foreach ($ultimos as $u): ?>
                <tr><td>#<?= $u['id_vehiculo'] ?></td><td><?= e($u['marca'] . ' ' . $u['modelo'] . ' ' . $u['anio']) ?></td><td><?= money($u['precio']) ?></td></tr>
            <?php endforeach; ?>
        </tbody></table></div>
        <a class="btn" href="vehiculos.php?action=form">+ Publicar vehículo</a>
    </section>
</div>
<?php footer_html();
