<?php
require __DIR__ . '/inc/auth.php';
$u = require_login();

if (!class_exists('ZipArchive')) {
    flash('error', 'Falta la extensión "zip" de PHP. En XAMPP: abre php.ini, activa extension=zip y reinicia Apache.');
    redirect('mensajes.php');
}

[$where, $params, $q, $estado] = filtro_mensajes($_GET);
$st = db()->prepare("
    SELECT m.*, a.nombre AS atendido_nombre
    FROM mensajes m LEFT JOIN usuarios a ON a.id = m.atendido_por
    $where ORDER BY m.created_at DESC, m.id DESC LIMIT 5000");
$st->execute($params);
$filas = $st->fetchAll();
audit((int)$u['id'], 'mensajes.exportados', 'XLSX · ' . count($filas) . ' filas');

/* ---------- utilidades XML ---------- */
function x($s): string
{
    $s = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string)$s) ?? '';
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}
function celda(string $ref, $v, int $estilo, bool $numero = false): string
{
    if ($v === null || $v === '') return '<c r="' . $ref . '" s="' . $estilo . '"/>';
    if ($numero) return '<c r="' . $ref . '" s="' . $estilo . '"><v>' . (int)$v . '</v></c>';
    return '<c r="' . $ref . '" s="' . $estilo . '" t="inlineStr"><is><t xml:space="preserve">' . x($v) . '</t></is></c>';
}

/* ---------- logo (PNG; Excel no admite WebP, se convierte con GD) ---------- */
function logo_png(): ?string
{
    $candidatos = [__DIR__ . '/assets/logo.png', __DIR__ . '/assets/logo1.webp', __DIR__ . '/../imagenes/logo1.webp'];
    foreach ($candidatos as $f) {
        if (!is_file($f)) continue;
        $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
        if ($ext === 'png') return file_get_contents($f) ?: null;
        if ($ext === 'webp' && function_exists('imagecreatefromwebp')) {
            $im = @imagecreatefromwebp($f);
            if (!$im) continue;
            imagealphablending($im, false);
            imagesavealpha($im, true);
            ob_start(); imagepng($im); $png = ob_get_clean();
            imagedestroy($im);
            if ($png) return $png;
        }
    }
    return null;
}

$png = logo_png();
$dim = $png ? @getimagesizefromstring($png) : false;
if (!$dim) $png = null;

/* ---------- hoja ---------- */
$cabeceras = ['N°', 'Recibido', 'Nombres y apellidos', 'Empresa', 'Teléfono', 'Correo electrónico', 'Mensaje', 'Estado', 'Atendido por', 'Nota interna'];
$letras    = range('A', 'J');
$anchos    = [7, 17, 28, 26, 16, 32, 60, 14, 20, 40];
$estiloEstado = ['nuevo' => 6, 'en_proceso' => 7, 'respondido' => 8, 'archivado' => 9];

$filtroTxt = [];
if ($estado !== '') $filtroTxt[] = 'Estado: ' . estado_info($estado)[0];
if ($q !== '')      $filtroTxt[] = 'Búsqueda: “' . $q . '”';
$subtitulo = 'Generado el ' . date('d/m/Y H:i') . ' por ' . $u['nombre'] . '  ·  '
           . ($filtroTxt ? implode(' · ', $filtroTxt) : 'Todos los mensajes') . '  ·  ' . count($filas) . ' registro(s)';

$rows  = '<row r="1" ht="58" customHeight="1">' . celda('C1', 'Mensajes de contacto · Smart Talent Group', 1) . '</row>';
$rows .= '<row r="2" ht="20" customHeight="1">' . celda('A2', $subtitulo, 2) . '</row>';
$rows .= '<row r="3" ht="8" customHeight="1"/>';
$rows .= '<row r="4" ht="28" customHeight="1">';
foreach ($cabeceras as $i => $c) $rows .= celda($letras[$i] . '4', $c, 3);
$rows .= '</row>';

$r = 5;
foreach ($filas as $m) {
    $est = estado_info($m['estado'])[0];
    $rows .= '<row r="' . $r . '">'
        . celda("A$r", $m['id'], 5, true)
        . celda("B$r", fecha($m['created_at']), 5)
        . celda("C$r", $m['nombres'], 4)
        . celda("D$r", $m['empresa'], 4)
        . celda("E$r", $m['telefono'], 5)
        . celda("F$r", $m['email'], 4)
        . celda("G$r", $m['mensaje'], 4)
        . celda("H$r", $est, $estiloEstado[$m['estado']] ?? 5)
        . celda("I$r", $m['atendido_nombre'], 4)
        . celda("J$r", $m['nota_interna'], 4)
        . '</row>';
    $r++;
}
$ultima = max(4, $r - 1);

$cols = '<cols>';
foreach ($anchos as $i => $w) $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
$cols .= '</cols>';

$sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
 . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
 . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
 . '<dimension ref="A1:J' . $ultima . '"/>'
 . '<sheetViews><sheetView workbookViewId="0" showGridLines="0"><pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A5" sqref="A5"/></sheetView></sheetViews>'
 . '<sheetFormatPr defaultRowHeight="15"/>' . $cols
 . '<sheetData>' . $rows . '</sheetData>'
 . '<autoFilter ref="A4:J' . $ultima . '"/>'
 . '<mergeCells count="2"><mergeCell ref="C1:J1"/><mergeCell ref="A2:J2"/></mergeCells>'
 . '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>'
 . '<pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
 . ($png ? '<drawing r:id="rId1"/>' : '')
 . '</worksheet>';

/* ---------- estilos ---------- */
function fuente(string $color, bool $negrita = false, int $tam = 10): string
{
    return '<font>' . ($negrita ? '<b/>' : '') . '<sz val="' . $tam . '"/><color rgb="FF' . $color . '"/><name val="Calibri"/></font>';
}
function relleno(string $c): string { return '<fill><patternFill patternType="solid"><fgColor rgb="FF' . $c . '"/><bgColor indexed="64"/></patternFill></fill>'; }
function xf(int $font, int $fill, int $borde, string $h, string $v, bool $wrap): string
{
    return '<xf numFmtId="0" fontId="' . $font . '" fillId="' . $fill . '" borderId="' . $borde . '" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
         . '<alignment horizontal="' . $h . '" vertical="' . $v . '"' . ($wrap ? ' wrapText="1"' : '') . '/></xf>';
}
$lado = '<color rgb="FFE2E8F0"/>';
$styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
 . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
 . '<fonts count="8">' . fuente('0A0A0C') . fuente('FFFFFF', true) . fuente('0A0A0C', true, 18) . fuente('64748B')
   . fuente('B00C39', true) . fuente('C05800', true) . fuente('127D70', true) . fuente('64748B', true) . '</fonts>'
 . '<fills count="7"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
   . relleno('1CB5A2') . relleno('FDE8EE') . relleno('FEF3E6') . relleno('E8F8F5') . relleno('F1F5F9') . '</fills>'
 . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
   . '<border><left style="thin">' . $lado . '</left><right style="thin">' . $lado . '</right><top style="thin">' . $lado . '</top><bottom style="thin">' . $lado . '</bottom><diagonal/></border></borders>'
 . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
 . '<cellXfs count="10">'
   . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
   . xf(2, 0, 0, 'left', 'center', false)    // 1 título
   . xf(3, 0, 0, 'left', 'center', false)    // 2 subtítulo
   . xf(1, 2, 1, 'center', 'center', true)   // 3 cabecera
   . xf(0, 0, 1, 'left', 'top', true)        // 4 texto
   . xf(0, 0, 1, 'center', 'top', true)      // 5 centrado
   . xf(4, 3, 1, 'center', 'top', false)     // 6 nuevo
   . xf(5, 4, 1, 'center', 'top', false)     // 7 en proceso
   . xf(6, 5, 1, 'center', 'top', false)     // 8 respondido
   . xf(7, 6, 1, 'center', 'top', false)     // 9 archivado
 . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';

/* ---------- paquete .xlsx ---------- */
$ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
 . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/>'
 . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
 . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
 . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
 . ($png ? '<Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>' : '')
 . '</Types>';
$rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
 . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>';
$wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
 . '<sheets><sheet name="Mensajes" sheetId="1" r:id="rId1"/></sheets>'
 . '<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">Mensajes!$A$4:$J$' . $ultima . '</definedName></definedNames></workbook>';
$wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
 . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
 . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';

$tmp = tempnam(sys_get_temp_dir(), 'stgx');
$zip = new ZipArchive();
if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    flash('error', 'No pude crear el archivo de Excel.');
    redirect('mensajes.php');
}
$zip->addFromString('[Content_Types].xml', $ct);
$zip->addFromString('_rels/.rels', $rels);
$zip->addFromString('xl/workbook.xml', $wb);
$zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);
$zip->addFromString('xl/styles.xml', $styles);
$zip->addFromString('xl/worksheets/sheet1.xml', $sheet);

if ($png) {
    $alto = 50;
    $ancho = (int)round($dim[0] * $alto / $dim[1]);
    if ($ancho > 170) { $ancho = 170; $alto = (int)round($dim[1] * $ancho / $dim[0]); }
    $cx = $ancho * 9525; $cy = $alto * 9525;
    $zip->addFromString('xl/worksheets/_rels/sheet1.xml.rels',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
      . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing" Target="../drawings/drawing1.xml"/></Relationships>');
    $zip->addFromString('xl/drawings/drawing1.xml',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
      . '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main">'
      . '<xdr:oneCellAnchor><xdr:from><xdr:col>0</xdr:col><xdr:colOff>76200</xdr:colOff><xdr:row>0</xdr:row><xdr:rowOff>47625</xdr:rowOff></xdr:from>'
      . '<xdr:ext cx="' . $cx . '" cy="' . $cy . '"/>'
      . '<xdr:pic><xdr:nvPicPr><xdr:cNvPr id="2" name="Logo"/><xdr:cNvPicPr><a:picLocks noChangeAspect="1"/></xdr:cNvPicPr></xdr:nvPicPr>'
      . '<xdr:blipFill><a:blip xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" r:embed="rId1"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill>'
      . '<xdr:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr></xdr:pic>'
      . '<xdr:clientData/></xdr:oneCellAnchor></xdr:wsDr>');
    $zip->addFromString('xl/drawings/_rels/drawing1.xml.rels',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
      . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="../media/logo.png"/></Relationships>');
    $zip->addFromString('xl/media/logo.png', $png);
}
$zip->close();

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="Mensajes-STG-' . date('Y-m-d') . '.xlsx"');
header('Content-Length: ' . filesize($tmp));
readfile($tmp);
@unlink($tmp);
