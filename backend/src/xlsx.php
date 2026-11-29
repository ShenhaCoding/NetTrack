<?php
// Excel files (.xlsx): Export Excel on the Devices page and Download Excel on Reports.
// Unlike a CSV file, an .xlsx file can say how wide each column is, so it opens readable:
// every column as wide as its text, a bold header row that stays at the top while you scroll,
// filter buttons in the header, and real numbers, dates and percentages.
// (The CSV export is still there for Import CSV: a CSV file can't hold any of this.)

// The devices as they are filtered and sorted on the Devices page
function send_devices_xlsx(array $devices): never
{
    $rows = [];
    foreach ($devices as $device) {
        $auto = (bool) $device['auto_check'];
        $rows[] = [
            $device['name'], $device['type'], $device['ip_address'], $device['mac_address'] ?? '',
            $device['location'], $device['manufacturer'] ?? '', ucfirst($device['status']),
            $auto ? 'Automatic (ping)' : 'Manual',
            device_uptime((int) $device['id']),
            $auto ? $device['last_checked_at'] : null,
            $auto ? $device['response_ms'] : null,
            $device['created_at'],
            $device['notes'] ?? '',
        ];
    }
    send_xlsx('nettrack-devices-' . date('Y-m-d') . '.xlsx', 'Devices', [
        'Name'               => 'text',
        'Type'               => 'text',
        'IP address'         => 'text',
        'MAC address'        => 'text',
        'Location'           => 'text',
        'Manufacturer'       => 'text',
        'Status'             => 'text',
        'Checked'            => 'text',
        'Uptime (7 days)'    => 'percent',
        'Last checked'       => 'datetime',
        'Response time (ms)' => 'number',
        'Added'              => 'date',
        'Notes'              => 'text',
    ], $rows);
}

// The Reports page's numbers per day. Empty cells = no history yet that day.
function send_report_xlsx(array $days): never
{
    $rows = array_map(fn($day) => [$day['date'], $day['total'], $day['online'], $day['offline'], $day['maintenance']], $days);
    send_xlsx('nettrack-report-' . count($days) . '-days-' . date('Y-m-d') . '.xlsx', 'Last ' . count($days) . ' days', [
        'Date'          => 'date',
        'Total devices' => 'number',
        'Online'        => 'number',
        'Offline'       => 'number',
        'Maintenance'   => 'number',
    ], $rows);
}

// Send an Excel file download with one sheet.
// $columns: ['Header' => type], type = text, number, percent (99.5 = 99.5%), date or datetime
// ('2026-11-29 10:15:00'). $rows: one list of values per row, in the same order. null = empty.
function send_xlsx(string $filename, string $sheetName, array $columns, array $rows): never
{
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store');
    echo xlsx_file($sheetName, $columns, $rows);
    exit;
}

// ---- How an .xlsx file is made ----
// It's a zip of a few XML files: the sheet (cells and column widths), the styles (bold header,
// date and % formats) and some fixed files that tie them together.

// The cell styles in styles.xml: 0 = normal, 1 = header, 2 = date, 3 = date and time, 4 = %
const XLSX_STYLES = ['header' => 1, 'date' => 2, 'datetime' => 3, 'percent' => 4];
const XLSX_MAX_WIDTH = 60; // a long note doesn't make its column wider than this

function xlsx_file(string $sheetName, array $columns, array $rows): string
{
    $types = array_values($columns);
    $lastColumn = xlsx_column_name(count($columns) - 1);
    $lastRow = count($rows) + 1;
    $lastCell = $lastColumn . $lastRow;

    // The header row. Each column starts as wide as its header, plus room for the filter button.
    $widths = [];
    $header = '';
    foreach (array_keys($columns) as $i => $label) {
        $header .= xlsx_text_cell(xlsx_column_name($i) . '1', $label, XLSX_STYLES['header']);
        $widths[$i] = mb_strlen($label) + 5;
    }
    $sheetRows = "<row r=\"1\">$header</row>";

    // One row per item; a column grows to fit its longest value
    foreach (array_values($rows) as $r => $row) {
        $line = '';
        foreach ($types as $i => $type) {
            $value = $row[$i] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            $line .= xlsx_cell(xlsx_column_name($i) . ($r + 2), $type, $value);
            $widths[$i] = max($widths[$i], xlsx_shown_length($type, $value) + 2);
        }
        $sheetRows .= '<row r="' . ($r + 2) . "\">$line</row>";
    }

    $cols = '';
    foreach ($widths as $i => $width) {
        $cols .= sprintf('<col min="%d" max="%d" width="%d" customWidth="1"/>', $i + 1, $i + 1, min($width, XLSX_MAX_WIDTH));
    }

    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    $main = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
    $r = 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
    $rels = 'xmlns="http://schemas.openxmlformats.org/package/2006/relationships"';
    $type = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $sheetName = xlsx_sheet_name($sheetName);
    $filterRange = "'" . str_replace("'", "''", $sheetName) . "'!\$A\$1:\$$lastColumn\$$lastRow"; // 'Devices'!$A$1:$M$5

    return xlsx_zip([
        '[Content_Types].xml' => $xml . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>',
        '_rels/.rels' => $xml . "<Relationships $rels>"
            . "<Relationship Id=\"rId1\" Type=\"$type/officeDocument\" Target=\"xl/workbook.xml\"/>"
            . '</Relationships>',
        'xl/workbook.xml' => $xml . "<workbook $main $r>"
            . '<sheets><sheet name="' . xlsx_escape($sheetName) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">' . xlsx_escape($filterRange) . '</definedName></definedNames>'
            . '</workbook>',
        'xl/_rels/workbook.xml.rels' => $xml . "<Relationships $rels>"
            . "<Relationship Id=\"rId1\" Type=\"$type/worksheet\" Target=\"worksheets/sheet1.xml\"/>"
            . "<Relationship Id=\"rId2\" Type=\"$type/styles\" Target=\"styles.xml\"/>"
            . '</Relationships>',
        'xl/styles.xml' => $xml . "<styleSheet $main>"
            . '<numFmts count="3"><numFmt numFmtId="164" formatCode="mmm d, yyyy"/>'
            . '<numFmt numFmtId="165" formatCode="mmm d, yyyy h:mm AM/PM"/><numFmt numFmtId="166" formatCode="0.0%"/></numFmts>'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/><family val="2"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left/><right/><top/><bottom style="thin"><color rgb="FF94A3B8"/></bottom><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="5">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="166" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>',
        // The header row stays at the top while you scroll (frozen), and has filter buttons
        'xl/worksheets/sheet1.xml' => $xml . "<worksheet $main $r>"
            . "<dimension ref=\"A1:$lastCell\"/>"
            . '<sheetViews><sheetView tabSelected="1" workbookViewId="0">'
            . '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
            . '<selection pane="bottomLeft" activeCell="A2" sqref="A2"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/>'
            . "<cols>$cols</cols>"
            . "<sheetData>$sheetRows</sheetData>"
            . "<autoFilter ref=\"A1:$lastCell\"/>"
            . '</worksheet>',
    ]);
}

function xlsx_cell(string $ref, string $type, string|int|float $value): string
{
    return match ($type) {
        'number'   => "<c r=\"$ref\"><v>" . (float) $value . '</v></c>',
        'percent'  => "<c r=\"$ref\" s=\"" . XLSX_STYLES['percent'] . '"><v>' . round((float) $value / 100, 6) . '</v></c>',
        'date', 'datetime' => "<c r=\"$ref\" s=\"" . XLSX_STYLES[$type] . '"><v>' . xlsx_date_number((string) $value) . '</v></c>',
        default    => xlsx_text_cell($ref, (string) $value),
    };
}

// Text is always plain text in an .xlsx file: "=SUM(A1)" stays words, it's never run as a formula.
function xlsx_text_cell(string $ref, string $text, int $style = 0): string
{
    $s = $style ? " s=\"$style\"" : '';
    return "<c r=\"$ref\"$s t=\"inlineStr\"><is><t xml:space=\"preserve\">" . xlsx_escape($text) . '</t></is></c>';
}

// Excel keeps a date as the number of days since Dec 30, 1899 (the time is the part after the dot).
function xlsx_date_number(string $datetime): float
{
    $seconds = (new DateTimeImmutable($datetime, new DateTimeZone('UTC')))->getTimestamp();
    return round($seconds / 86400 + 25569, 6);
}

// About how many characters a value takes on screen, for the column width
function xlsx_shown_length(string $type, string|int|float $value): int
{
    return match ($type) {
        'date'     => 12, // Nov 29, 2026
        'datetime' => 21, // Nov 29, 2026 10:15 AM
        'percent'  => strlen(number_format((float) $value, 1)) + 1,
        default    => max(array_map('mb_strlen', explode("\n", (string) $value))),
    };
}

// A, B, ... Z, AA, AB, ...
function xlsx_column_name(int $index): string
{
    $name = '';
    for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
        $name = chr(65 + ($n - 1) % 26) . $name;
    }
    return $name;
}

// Sheet names: at most 31 characters, without \ / ? * [ ] :
function xlsx_sheet_name(string $name): string
{
    return mb_substr(trim(preg_replace('~[\\\\/?*\[\]:]~', ' ', $name)), 0, 31) ?: 'Sheet1';
}

// Text for XML: & < > " ' escaped, and the control characters XML doesn't allow removed
function xlsx_escape(string $text): string
{
    $text = htmlspecialchars($text, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text);
}

// Pack files into a zip, compressed (PHP's zip extension isn't in the Docker image, and a zip
// is simple: each file with a short header, then a list of the files at the end).
function xlsx_zip(array $files): string
{
    $now = getdate();
    $time = ($now['hours'] << 11) | ($now['minutes'] << 5) | intdiv($now['seconds'], 2);
    $date = (($now['year'] - 1980) << 9) | ($now['mon'] << 5) | $now['mday'];

    $zip = '';
    $list = '';
    foreach ($files as $name => $data) {
        $packed = gzdeflate($data);
        $crc = crc32($data);
        $offset = strlen($zip);
        // version 2.0, no flags, deflate (8), time, date, checksum, sizes, name length, no extra
        $zip .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 8, $time, $date, $crc, strlen($packed), strlen($data), strlen($name), 0)
            . $name . $packed;
        $list .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 8, $time, $date, $crc, strlen($packed), strlen($data),
                strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
    }
    return $zip . $list . pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($list), strlen($zip), 0);
}
