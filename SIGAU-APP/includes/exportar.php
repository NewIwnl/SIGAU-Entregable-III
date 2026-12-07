<?php
// Exportación de reportes a Excel (.xlsx real, con fechas y montos con formato) y a CSV compatible con Excel.
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Acceso denegado.');
}

const COLS_DINERO = ['Facturado','Recaudado','En_conciliacion','Cartera','Monto_pagado','Monto_orden','Monto','Saldo'];

function es_fecha_sql($v): bool { return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $v) === 1; }
function serial_excel(string $v): float {
    $d = new DateTime($v, new DateTimeZone('UTC'));
    return $d->getTimestamp() / 86400 + 25569;
}
function col_letra(int $i): string { $s = ''; $i++; while ($i > 0) { $m = ($i - 1) % 26; $s = chr(65 + $m) . $s; $i = intdiv($i - 1, 26); } return $s; }
function x(string $t): string { return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $t), ENT_XML1 | ENT_QUOTES, 'UTF-8'); }
function limpiar_nombre_archivo(string $nombre): string {
    $limpio = preg_replace('/[^A-Za-z0-9_\-]/', '_', $nombre);
    return $limpio !== '' ? $limpio : 'reporte_sigau';
}
function sanitizar_celda_csv($v): string {
    $s = (string)$v;
    if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $s;
    }
    return $s;
}

function csv_descargar(string $nombre, array $rows): void {
    $safeName = limpiar_nombre_archivo($nombre);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $safeName . '.csv"');
    $o = fopen('php://output', 'w');
    fwrite($o, "\xEF\xBB\xBF");
    fwrite($o, "sep=;\r\n");
    fwrite($o, "Tema;" . sanitizar_celda_csv($safeName) . "\r\n");   // Excel (cualquier idioma) separa las columnas con punto y coma
    if ($rows) fputcsv($o, array_map(fn($k) => sanitizar_celda_csv(str_replace('_', ' ', (string)$k)), array_keys($rows[0])), ';');
    foreach ($rows as $r) {
        $linea = [];
        foreach ($r as $k => $v) {
            if ($v === null) $linea[] = '';
            elseif (es_fecha_sql($v)) $linea[] = date(strlen($v) > 10 ? 'd/m/Y H:i' : 'd/m/Y', strtotime($v));
            elseif (in_array($k, COLS_DINERO, true) && is_numeric($v)) $linea[] = number_format((float)$v, 2, '.', '');
            else $linea[] = sanitizar_celda_csv($v);
        }
        fputcsv($o, $linea, ';');
    }
    fclose($o);
}

function xlsx_descargar(string $nombre, string $titulo, array $rows): bool {
    if (!class_exists('ZipArchive')) return false;
    $safeName = limpiar_nombre_archivo($nombre);
    $tmp = tempnam(sys_get_temp_dir(), 'sig');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) return false;
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . x(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $titulo), 0, 31)) . '" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    // Estilos: 0 normal, 1 encabezado, 2 fecha y hora, 3 fecha, 4 dinero
    $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="3"><numFmt numFmtId="164" formatCode="dd/mm/yyyy\ hh:mm"/><numFmt numFmtId="165" formatCode="dd/mm/yyyy"/><numFmt numFmtId="166" formatCode="&quot;$&quot;\ #,##0.00"/></numFmts><fonts count="2"><font><sz val="11"/><name val="Helvetica"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Helvetica"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1F4E79"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="5"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="166" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs></styleSheet>');
    $filas = '';
    $n = 1; $ancho = [];
    if ($rows) {
        $cols = array_keys($rows[0]);
        $filas .= '<row r="1">';
        foreach ($cols as $i => $k) { $t = str_replace('_', ' ', $k); $filas .= '<c r="' . col_letra($i) . '1" s="1" t="inlineStr"><is><t>' . x($t) . '</t></is></c>'; $ancho[$i] = mb_strlen($t) + 4; }
        $filas .= '</row>';
        foreach ($rows as $r) {
            $n++; $filas .= '<row r="' . $n . '">'; $i = 0;
            foreach ($r as $k => $v) {
                $ref = col_letra($i) . $n;
                if ($v === null || $v === '') { $i++; continue; }
                if (es_fecha_sql($v)) { $filas .= '<c r="' . $ref . '" s="' . (strlen($v) > 10 ? 2 : 3) . '"><v>' . serial_excel($v) . '</v></c>'; $ancho[$i] = max($ancho[$i], 18); }
                elseif (is_numeric($v) && in_array($k, COLS_DINERO, true)) { $filas .= '<c r="' . $ref . '" s="4"><v>' . (float)$v . '</v></c>'; $ancho[$i] = max($ancho[$i], 14); }
                elseif (is_numeric($v) && !preg_match('/^0\d/', (string)$v)) { $filas .= '<c r="' . $ref . '"><v>' . (float)$v . '</v></c>'; }
                else { $filas .= '<c r="' . $ref . '" t="inlineStr"><is><t>' . x((string)$v) . '</t></is></c>'; $ancho[$i] = max($ancho[$i], min(50, mb_strlen((string)$v) + 2)); }
                $i++;
            }
            $filas .= '</row>';
        }
    }
    $cols = '<cols>';
    foreach ($ancho as $i => $w) $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
    $cols .= '</cols>';
    $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>' . ($ancho ? $cols : '') . '<sheetData>' . $filas . '</sheetData></worksheet>');
    $zip->close();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $safeName . '.xlsx"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    unlink($tmp);
    return true;
}
