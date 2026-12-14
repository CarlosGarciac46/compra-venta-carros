<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$pdo = db();

header_html('Dashboard analítico', 'dashboard');

$existe = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables
                            WHERE table_schema = DATABASE() AND table_name = 'ml_predicciones'")->fetchColumn() > 0;
if (!$existe) {
    echo '<section class="hero"><h1>Dashboard analítico</h1>'
       . '<p>Todavía no se han generado los resultados de los modelos de minería de datos. Ejecuta en una terminal, '
       . 'desde la carpeta del proyecto:</p><pre>pip install -r mineria/requirements.txt' . "\n" . 'python mineria/entrenar_modelos.py</pre></section>';
    footer_html();
    exit;
}

/* ---------------------------- Métricas de los modelos ---------------------------- */
$m = [];
foreach ($pdo->query('SELECT modelo, metrica, conjunto, valor FROM ml_metricas') as $r) {
    $m[$r['modelo']][$r['metrica']][$r['conjunto']] = (float)$r['valor'];
}
$mejorReg = null;
$mejorClf = null;
foreach ($m as $k => $v) {
    if (str_starts_with($k, 'regresion_') && ($mejorReg === null || $v['rmse']['test'] < $m[$mejorReg]['rmse']['test'])) {
        $mejorReg = $k;
    }
    if (str_starts_with($k, 'clasificacion_') && isset($v['roc_auc']['test'])
        && ($mejorClf === null || $v['roc_auc']['test'] > $m[$mejorClf]['roc_auc']['test'])) {
        $mejorClf = $k;
    }
}
$nombreModelo = fn(?string $k): string => $k === null ? '—' : ucfirst(str_replace('_', ' ', preg_replace('/^[a-z]+_/', '', $k)));

/* -------------------------------- Filtros -------------------------------- */
$marca = trim((string)($_GET['marca'] ?? ''));
$alertaF = trim((string)($_GET['alerta'] ?? ''));
$where = '1=1';
$params = [];
if ($marca !== '') { $where .= ' AND ma.nombre = ?'; $params[] = $marca; }
if (in_array($alertaF, ['sobrevalorado', 'justo', 'subvalorado'], true)) { $where .= ' AND p.alerta = ?'; $params[] = $alertaF; }

$sql = "SELECT v.id_vehiculo, ma.nombre AS marca, mo.nombre AS modelo, v.anio, v.precio, v.estado,
               p.precio_predicho, p.desviacion_pct, p.alerta, p.id_cluster
        FROM ml_predicciones p
        JOIN vehiculos v ON v.id_vehiculo = p.id_vehiculo
        JOIN modelos mo ON mo.id_modelo = v.id_modelo
        JOIN marcas ma ON ma.id_marca = mo.id_marca
        WHERE $where";
$st = $pdo->prepare($sql);
$st->execute($params);
$filas = $st->fetchAll();

$marcas = $pdo->query('SELECT nombre FROM marcas ORDER BY nombre')->fetchAll(PDO::FETCH_COLUMN);
$clusters = $pdo->query('SELECT * FROM ml_clusters ORDER BY precio_medio')->fetchAll();
$impReg = $pdo->query("SELECT variable, importancia FROM ml_importancias WHERE modelo = 'regresion' ORDER BY importancia DESC LIMIT 8")->fetchAll();
$pendientes = (int)$pdo->query('SELECT COUNT(*) FROM vehiculos v LEFT JOIN ml_predicciones p ON p.id_vehiculo = v.id_vehiculo
                                WHERE p.id_vehiculo IS NULL')->fetchColumn();

$conteoAlerta = ['sobrevalorado' => 0, 'justo' => 0, 'subvalorado' => 0];
$puntos = ['sobrevalorado' => [], 'justo' => [], 'subvalorado' => []];
foreach ($filas as $f) {
    $conteoAlerta[$f['alerta']]++;
    $puntos[$f['alerta']][] = ['x' => (float)$f['precio_predicho'], 'y' => (float)$f['precio'],
                               'l' => '#' . $f['id_vehiculo'] . ' ' . $f['marca'] . ' ' . $f['modelo'] . ' ' . $f['anio']];
}
$subval = $filas;
usort($subval, fn($a, $b) => (float)$a['desviacion_pct'] <=> (float)$b['desviacion_pct']);
$sobreval = array_reverse($subval);
$subval = array_slice($subval, 0, 8);
$sobreval = array_slice($sobreval, 0, 8);

$grafico = [
    'puntos' => $puntos,
    'alertas' => array_values($conteoAlerta),
    'clusters' => ['nombres' => array_column($clusters, 'nombre'), 'precio' => array_map('floatval', array_column($clusters, 'precio_medio')),
                   'n' => array_map('intval', array_column($clusters, 'n'))],
    'imp' => ['v' => array_column($impReg, 'variable'), 'i' => array_map('floatval', array_column($impReg, 'importancia'))],
];
$fila = function (array $f): string {
    return '<tr><td>#' . (int)$f['id_vehiculo'] . '</td><td>' . e($f['marca'] . ' ' . $f['modelo'] . ' ' . $f['anio']) . '</td><td>'
         . money($f['precio']) . '</td><td>' . money($f['precio_predicho']) . '</td><td>'
         . ($f['desviacion_pct'] > 0 ? '+' : '') . number_format((float)$f['desviacion_pct'], 1) . '%</td></tr>';
};
?>
<section>
    <h1>Dashboard analítico</h1>
    <p class="meta">Resultados de los modelos de minería de datos (regresión, agrupamiento y clasificación) leídos de la base de datos en tiempo real.</p>
</section>

<?php if ($pendientes > 0): ?>
    <div class="aviso"><strong><?= $pendientes ?> vehículo(s) nuevo(s)</strong> aún no tienen valoración. Ejecuta
        <code>python mineria/entrenar_modelos.py --actualizar</code> y recarga esta página para ver la inferencia.</div>
<?php endif; ?>

<form class="filtros" method="get">
    <label>Marca
        <select name="marca">
            <option value="">Todas</option>
            <?php foreach ($marcas as $n): ?>
                <option value="<?= e($n) ?>" <?= $n === $marca ? 'selected' : '' ?>><?= e($n) ?></option>
            <?php endforeach; ?>
        </select></label>
    <label>Valoración
        <select name="alerta">
            <option value="">Todas</option>
            <?php foreach (['subvalorado' => 'Subvalorado', 'justo' => 'Precio justo', 'sobrevalorado' => 'Sobrevalorado'] as $k => $t): ?>
                <option value="<?= $k ?>" <?= $k === $alertaF ? 'selected' : '' ?>><?= $t ?></option>
            <?php endforeach; ?>
        </select></label>
    <button class="btn" type="submit">Filtrar</button>
    <a class="btn" href="dashboard.php">Limpiar</a>
</form>

<div class="kpis">
    <div class="kpi"><strong><?= number_format(count($filas)) ?></strong><span>Vehículos valorados</span></div>
    <div class="kpi"><strong><?= $mejorReg ? number_format($m[$mejorReg]['r2']['test'], 2) : '—' ?></strong><span>R² en prueba (<?= e($nombreModelo($mejorReg)) ?>)</span></div>
    <div class="kpi"><strong><?= $mejorReg ? money($m[$mejorReg]['rmse']['test']) : '—' ?></strong><span>RMSE en prueba</span></div>
    <div class="kpi"><strong><?= isset($m['agrupamiento']) ? (int)$m['agrupamiento']['k']['todos'] : '—' ?></strong><span>Segmentos (silueta <?= isset($m['agrupamiento']) ? number_format($m['agrupamiento']['silueta']['todos'], 2) : '—' ?>)</span></div>
    <div class="kpi"><strong><?= $conteoAlerta['sobrevalorado'] + $conteoAlerta['subvalorado'] ?></strong><span>Precios fuera de ±15 % del mercado estimado</span></div>
</div>

<div class="graf-grid">
    <div class="graf"><h3>Precio publicado vs. precio estimado</h3><div class="cv"><canvas id="gDispersion"></canvas></div>
        <p class="meta">Los puntos sobre la diagonal están sobrevalorados; los de abajo, subvalorados. Estimación fuera de muestra (validación cruzada).</p></div>
    <div class="graf"><h3>Valoración del inventario</h3><div class="cv"><canvas id="gAlertas"></canvas></div></div>
    <div class="graf"><h3>Segmentos de vehículos (K-Means)</h3><div class="cv"><canvas id="gClusters"></canvas></div></div>
    <div class="graf"><h3>Variables que más influyen en el precio</h3><div class="cv"><canvas id="gImp"></canvas></div></div>
</div>

<div class="dos-col">
    <section>
        <h2>Oportunidades de compra (subvalorados)</h2>
        <div class="tabla-wrap"><table>
            <thead><tr><th>ID</th><th>Vehículo</th><th>Publicado</th><th>Estimado</th><th>Desv.</th></tr></thead>
            <tbody><?php foreach ($subval as $f) echo $fila($f); ?></tbody></table></div>
    </section>
    <section>
        <h2>Precios a revisar (sobrevalorados)</h2>
        <div class="tabla-wrap"><table>
            <thead><tr><th>ID</th><th>Vehículo</th><th>Publicado</th><th>Estimado</th><th>Desv.</th></tr></thead>
            <tbody><?php foreach ($sobreval as $f) echo $fila($f); ?></tbody></table></div>
    </section>
</div>

<section>
    <h2>Perfil de los segmentos</h2>
    <div class="tabla-wrap"><table>
        <thead><tr><th>Segmento</th><th>Vehículos</th><th>Precio medio</th><th>Edad media</th><th>Km medio</th><th>Tipo frecuente</th><th>% vendidos</th></tr></thead>
        <tbody><?php foreach ($clusters as $c): ?>
            <tr><td><?= e($c['nombre']) ?></td><td><?= (int)$c['n'] ?></td><td><?= money($c['precio_medio']) ?></td>
                <td><?= number_format((float)$c['edad_media'], 1) ?> años</td><td><?= number_format((int)$c['km_medio']) ?></td>
                <td><?= e($c['tipo_frecuente']) ?></td><td><?= number_format((float)$c['pct_vendidos'], 1) ?>%</td></tr>
        <?php endforeach; ?></tbody></table></div>
</section>

<?php if ($mejorClf): ?>
<section>
    <h2>Clasificación: ¿se venderá el vehículo?</h2>
    <div class="aviso">Mejor modelo: <strong><?= e($nombreModelo($mejorClf)) ?></strong> · ROC-AUC en prueba
        <strong><?= number_format($m[$mejorClf]['roc_auc']['test'], 2) ?></strong>, F1
        <strong><?= number_format($m[$mejorClf]['f1']['test'], 2) ?></strong>, AUC en validación cruzada
        <strong><?= number_format($m[$mejorClf]['cv_auc']['cv'], 2) ?></strong>. Un AUC cercano a 0.50 equivale a azar:
        con las variables actuales <strong>no se puede predecir</strong> la venta, por eso este modelo no se usa para tomar decisiones.</div>
</section>
<?php endif; ?>

<script src="assets/chart.umd.min.js"></script>
<script>
const D = <?= json_encode($grafico, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const col = {sobrevalorado: '#dc2626', justo: '#9ca3af', subvalorado: '#16a34a'};
const usd = v => '$' + Number(v).toLocaleString('en-US');
new Chart(document.getElementById('gDispersion'), {
    type: 'scatter',
    data: {datasets: Object.keys(D.puntos).map(k => ({label: k, data: D.puntos[k], backgroundColor: col[k], pointRadius: 3}))},
    options: {maintainAspectRatio: false, scales: {x: {title: {display: true, text: 'Precio estimado (USD)'}}, y: {title: {display: true, text: 'Precio publicado (USD)'}}},
        plugins: {tooltip: {callbacks: {label: c => c.raw.l + ': publicado ' + usd(c.raw.y) + ' / estimado ' + usd(c.raw.x)}}}}
});
new Chart(document.getElementById('gAlertas'), {
    type: 'doughnut',
    data: {labels: ['Sobrevalorado', 'Precio justo', 'Subvalorado'], datasets: [{data: D.alertas, backgroundColor: [col.sobrevalorado, col.justo, col.subvalorado]}]},
    options: {maintainAspectRatio: false}
});
new Chart(document.getElementById('gClusters'), {
    type: 'bar',
    data: {labels: D.clusters.nombres, datasets: [{label: 'Precio medio (USD)', data: D.clusters.precio, backgroundColor: '#1d4ed8'}]},
    options: {maintainAspectRatio: false, plugins: {tooltip: {callbacks: {afterLabel: c => D.clusters.n[c.dataIndex] + ' vehículos'}}}}
});
new Chart(document.getElementById('gImp'), {
    type: 'bar',
    data: {labels: D.imp.v, datasets: [{label: 'Importancia por permutación', data: D.imp.i, backgroundColor: '#1d4ed8'}]},
    options: {maintainAspectRatio: false, indexAxis: 'y'}
});
</script>
<?php footer_html();
