<?php
require __DIR__ . '/inc/auth.php';
$u = require_login();

[$where, $params] = filtro_mensajes($_GET);
$st = db()->prepare("
    SELECT m.*, a.nombre AS atendido_nombre
    FROM mensajes m LEFT JOIN usuarios a ON a.id = m.atendido_por
    $where ORDER BY m.created_at DESC LIMIT 5000");
$st->execute($params);

audit((int)$u['id'], 'mensajes.exportados', 'CSV');

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="mensajes-' . date('Y-m-d') . '.csv"');

// Evita que Excel ejecute fórmulas escondidas en celdas (=, +, -, @)
$seguro = fn($v) => preg_match('/^[=+\-@\t\r]/', (string)$v) ? "'" . $v : (string)$v;

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM: Excel lee bien las tildes
fputcsv($out, ['ID', 'Fecha', 'Nombres', 'Empresa', 'Teléfono', 'Correo', 'Mensaje', 'Estado', 'Atendido por', 'Nota interna'], ',', '"', '');
foreach ($st as $m) {
    fputcsv($out, [
        $m['id'], fecha($m['created_at']), $seguro($m['nombres']), $seguro($m['empresa']), $seguro($m['telefono']),
        $seguro($m['email']), $seguro($m['mensaje']), estado_info($m['estado'])[0],
        $seguro($m['atendido_nombre']), $seguro($m['nota_interna']),
    ], ',', '"', '');
}
fclose($out);
