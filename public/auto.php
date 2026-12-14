<?php
declare(strict_types=1);
/**
 * Imagen (SVG) de un carro según su tipo y color.
 *   auto.php?t=sedan|hatchback|suv|pickup|van & c=blanco|negro|... & v=0|1|2|3
 * v=1 día, v=2 showroom, v=3 atardecer (el carro mira al otro lado), v=0 fondo transparente.
 * No consulta la base de datos: así toda foto del sistema es siempre de un carro.
 */

$tipos = [
    // body: carrocería | glass: vidrios | wx: ejes de ruedas | fx/rx: extremo delantero/trasero | ly: altura de luces
    // door: [x de la puerta, y superior] | h: manija
    'sedan' => [
        'body'  => 'M140,314 L140,284 Q140,270 158,267 L240,252 L305,210 Q315,202 330,202 L470,202 Q485,202 495,210 L545,250 L625,264 Q660,270 660,292 L660,314 Z',
        'glass' => ['M262,250 L318,216 L398,216 L398,250 Z', 'M412,216 L476,216 L516,250 L412,250 Z'],
        'wx' => [250, 550], 'fx' => 660, 'rx' => 140, 'ly' => 276, 'door' => [405, 216], 'h' => [372, 262],
    ],
    'hatchback' => [
        'body'  => 'M165,314 L165,284 Q165,270 182,267 L255,254 L320,208 Q330,200 345,200 L520,200 Q535,200 543,212 L585,264 Q632,270 636,292 L636,314 Z',
        'glass' => ['M272,252 L326,214 L400,214 L400,252 Z', 'M414,214 L515,214 L553,252 L414,252 Z'],
        'wx' => [255, 535], 'fx' => 636, 'rx' => 165, 'ly' => 278, 'door' => [407, 214], 'h' => [374, 262],
    ],
    'suv' => [
        'body'  => 'M150,316 L150,272 Q150,257 168,254 L245,242 L290,192 Q298,182 312,182 L560,182 Q575,182 582,194 L620,252 L640,256 Q662,260 662,282 L662,316 Z',
        'glass' => ['M262,240 L298,198 L400,198 L400,240 Z', 'M414,198 L552,198 L584,240 L414,240 Z'],
        'wx' => [255, 555], 'fx' => 662, 'rx' => 150, 'ly' => 276, 'door' => [407, 198], 'h' => [376, 258],
    ],
    'pickup' => [
        'body'  => 'M120,316 L120,288 Q120,276 138,272 L210,260 L258,212 Q266,204 280,204 L390,204 Q402,204 410,214 L432,254 L440,254 L440,242 L675,242 Q687,242 687,254 L687,316 Z',
        'glass' => ['M272,252 L296,218 L382,218 L396,252 Z'],
        'wx' => [235, 580], 'fx' => 687, 'rx' => 120, 'ly' => 280, 'door' => [336, 218], 'h' => [350, 262],
    ],
    'van' => [
        'body'  => 'M135,318 L135,252 Q135,237 150,232 L215,217 L260,152 Q268,142 282,142 L610,142 Q640,142 645,172 L660,262 L665,266 Q678,270 678,292 L678,318 Z',
        'glass' => ['M272,207 L295,160 L395,160 L395,207 Z', 'M412,160 L500,160 L500,207 L412,207 Z', 'M514,160 L602,160 L602,207 L514,207 Z'],
        'wx' => [245, 565], 'fx' => 678, 'rx' => 135, 'ly' => 282, 'door' => [405, 160], 'h' => [378, 250],
    ],
];

$colores = [
    'blanco' => '#f2f2ef', 'negro' => '#262830', 'gris' => '#8b919b', 'plata' => '#c4c9d1', 'rojo' => '#c8242c',
    'azul' => '#2054b8', 'verde' => '#2f7d50', 'beige' => '#d9c4a1', 'marron' => '#7b4f2f', 'naranja' => '#e8772e',
];

$tipo = (string)($_GET['t'] ?? 'sedan');
$tipo = isset($tipos[$tipo]) ? $tipo : 'sedan';
$c = strtolower(strtr((string)($_GET['c'] ?? ''), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u']));
$hex = $colores[$c] ?? $colores['gris'];
$v = (int)($_GET['v'] ?? 1);
$v = ($v >= 0 && $v <= 3) ? $v : 1;
$T = $tipos[$tipo];

/** Oscurece (f<1) o aclara (f>1) un color #rrggbb. */
function tono(string $hex, float $f): string
{
    $r = hexdec(substr($hex, 1, 2)); $g = hexdec(substr($hex, 3, 2)); $b = hexdec(substr($hex, 5, 2));
    $fn = fn(int $x): int => (int)max(0, min(255, $f <= 1 ? $x * $f : $x + (255 - $x) * ($f - 1)));
    return sprintf('#%02x%02x%02x', $fn($r), $fn($g), $fn($b));
}

$fondo = match ($v) {
    0 => '',
    2 => '<defs><radialGradient id="bg" cx="50%" cy="38%" r="75%"><stop offset="0" stop-color="#f4f6fa"/><stop offset="1" stop-color="#aab3c2"/></radialGradient>'
       . '<linearGradient id="fl" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#d3d9e3"/><stop offset="1" stop-color="#8f99aa"/></linearGradient></defs>'
       . '<rect width="800" height="480" fill="url(#bg)"/><rect y="372" width="800" height="108" fill="url(#fl)"/>'
       . '<rect x="0" y="368" width="800" height="4" fill="#ffffff" opacity=".6"/>',
    3 => '<defs><linearGradient id="bg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#4a3f8f"/><stop offset=".55" stop-color="#e5718a"/><stop offset="1" stop-color="#ffb26b"/></linearGradient></defs>'
       . '<rect width="800" height="480" fill="url(#bg)"/><circle cx="170" cy="300" r="62" fill="#ffd9a0" opacity=".9"/>'
       . '<rect y="372" width="800" height="108" fill="#2a2740"/><rect x="0" y="372" width="800" height="3" fill="#ffb26b" opacity=".7"/>',
    default => '<defs><linearGradient id="bg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#8fcfff"/><stop offset="1" stop-color="#e6f5ff"/></linearGradient></defs>'
       . '<rect width="800" height="480" fill="url(#bg)"/><circle cx="660" cy="80" r="38" fill="#fff6c9"/>'
       . '<ellipse cx="170" cy="95" rx="70" ry="18" fill="#fff" opacity=".85"/><ellipse cx="215" cy="82" rx="46" ry="16" fill="#fff" opacity=".85"/>'
       . '<ellipse cx="520" cy="140" rx="60" ry="14" fill="#fff" opacity=".7"/>'
       . '<rect y="372" width="800" height="108" fill="#5b6270"/><rect y="372" width="800" height="5" fill="#8b93a1"/>'
       . '<g fill="#e9edf3" opacity=".8"><rect x="40" y="432" width="90" height="8" rx="3"/><rect x="250" y="432" width="90" height="8" rx="3"/>'
       . '<rect x="460" y="432" width="90" height="8" rx="3"/><rect x="670" y="432" width="90" height="8" rx="3"/></g>',
};

$dark = tono($hex, .62);
$luzDelantera = '<rect x="' . ($T['fx'] - 22) . '" y="' . ($T['ly'] - 8) . '" width="20" height="10" rx="4" fill="#fff6c4" stroke="#e0c75a"/>';
$luzTrasera   = '<rect x="' . ($T['rx'] + 2) . '" y="' . ($T['ly'] - 4) . '" width="14" height="12" rx="3" fill="#e0262e"/>';

$ruedas = '';
foreach ($T['wx'] as $x) {
    $ruedas .= '<g transform="translate(' . $x . ' 338)"><circle r="41" fill="#15171c"/><circle r="26" fill="#d4d9e1"/><circle r="22" fill="#aeb4be"/>'
             . '<g stroke="#6f7682" stroke-width="5" stroke-linecap="round"><path d="M0,-18 L0,18 M-18,0 L18,0 M-13,-13 L13,13 M-13,13 L13,-13"/></g>'
             . '<circle r="7" fill="#444a55"/></g>';
}
$arcos = '';
foreach ($T['wx'] as $x) {
    $arcos .= '<circle cx="' . $x . '" cy="338" r="49" fill="#111318"/>';
}

$vidrios = '';
foreach ($T['glass'] as $g) {
    $vidrios .= '<path d="' . $g . '" fill="url(#vidrio)" stroke="' . $dark . '" stroke-width="2"/>';
}

$flip = $v === 3 ? ' transform="translate(800 0) scale(-1 1)"' : '';
$stroke = in_array($c, ['blanco', 'plata', 'beige'], true) ? 'rgba(0,0,0,.28)' : 'rgba(0,0,0,.15)';

$svg = '<?xml version="1.0" encoding="UTF-8"?>'
    . '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 480" width="800" height="480" role="img" aria-label="Carro ' . $tipo . ' ' . htmlspecialchars($c) . '">'
    . $fondo
    . '<defs>'
    . '<clipPath id="cb"><path d="' . $T['body'] . '"/></clipPath>'
    . '<linearGradient id="brillo" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fff" stop-opacity=".38"/><stop offset=".45" stop-color="#fff" stop-opacity="0"/><stop offset="1" stop-color="#000" stop-opacity=".22"/></linearGradient>'
    . '<linearGradient id="vidrio" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#bfe0f7"/><stop offset=".55" stop-color="#6b93b8"/><stop offset="1" stop-color="#3f5f80"/></linearGradient>'
    . '</defs>'
    . '<g' . $flip . '>'
    . '<ellipse cx="' . (($T['fx'] + $T['rx']) / 2) . '" cy="376" rx="' . (($T['fx'] - $T['rx']) / 2 + 20) . '" ry="13" fill="#000" opacity=".28"/>'
    . '<path d="' . $T['body'] . '" fill="' . $hex . '" stroke="' . $stroke . '" stroke-width="2.5" stroke-linejoin="round"/>'
    . '<g clip-path="url(#cb)">' . $arcos
    . '<rect x="100" y="296" width="640" height="22" fill="' . $dark . '" opacity=".55"/>'
    . '<path d="M' . $T['door'][0] . ',' . $T['door'][1] . ' L' . $T['door'][0] . ',300" stroke="' . $dark . '" stroke-width="2.5" opacity=".7"/>'
    . '</g>'
    . '<path d="' . $T['body'] . '" fill="url(#brillo)"/>'
    . $vidrios
    . '<rect x="' . $T['h'][0] . '" y="' . $T['h'][1] . '" width="22" height="5" rx="2.5" fill="' . $dark . '" opacity=".85"/>'
    . $luzDelantera . $luzTrasera
    . $ruedas
    . '</g></svg>';

header('Content-Type: image/svg+xml; charset=utf-8');
header('Cache-Control: public, max-age=604800, immutable');
echo $svg;
