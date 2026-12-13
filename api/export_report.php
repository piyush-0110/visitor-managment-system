<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
requireLogin(['admin', 'security']);

if (!enforceRateLimit('api_export_report', 15, 60)) {
    http_response_code(429);
    exit('Rate limit exceeded. Please wait a moment and try again.');
}

$format = strtolower(trim($_GET['format'] ?? 'csv'));
if (!in_array($format, ['csv', 'pdf'], true)) {
    $format = 'csv';
}

$rows = $pdo->query("
    SELECT v.visit_id, vis.name AS visitor_name, vis.phone, vis.organization,
           COALESCE(u.name, v.custom_host_name, 'Unassigned') AS host_name,
           v.purpose, v.status, v.check_in_time, v.check_out_time
    FROM visits v
    JOIN visitors vis ON v.visitor_id = vis.visitor_id
    LEFT JOIN users u ON v.host_id = u.user_id
    ORDER BY v.visit_id DESC
")->fetchAll();

$sanitizeCsvCell = static function ($val): string {
    $str = (string)$val;
    if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        $str = "'" . $str;
    }
    return $str;
};

if ($format === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="vms_report_ist_' . date('Ymd_His') . '.csv"');
    header('X-Content-Type-Options: nosniff');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Visit ID', 'Visitor Name', 'Phone', 'Organization', 'Host', 'Purpose', 'Status', 'Check-In (IST)', 'Check-Out (IST)']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $sanitizeCsvCell($r['visit_id']),
            $sanitizeCsvCell($r['visitor_name']),
            $sanitizeCsvCell($r['phone']),
            $sanitizeCsvCell($r['organization'] ?: ''),
            $sanitizeCsvCell($r['host_name']),
            $sanitizeCsvCell($r['purpose']),
            $sanitizeCsvCell($r['status']),
            $sanitizeCsvCell($r['check_in_time'] ?: ''),
            $sanitizeCsvCell($r['check_out_time'] ?: ''),
        ]);
    }
    fclose($out);
    exit;
}

$lines = [
    "Smart VMS Report (IST) - " . date('d M Y h:i A'),
    "------------------------------------------------------------"
];
foreach ($rows as $r) {
    $line = sprintf(
        "#%d | %s | %s | %s | %s",
        (int)$r['visit_id'],
        (string)$r['visitor_name'],
        (string)($r['organization'] ?: 'No Org'),
        (string)$r['status'],
        (string)($r['check_in_time'] ?: 'N/A')
    );
    $lines[] = preg_replace('/[^\x20-\x7E]/', '', substr($line, 0, 95));
}

$streamContent = "BT\n/F1 10 Tf\n40 760 Td\n14 TL\n";
foreach ($lines as $idx => $txt) {
    $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $txt);
    $streamContent .= ($idx === 0 ? "" : "T*\n") . "({$escaped}) Tj\n";
}
$streamContent .= "ET\n";

$pdf  = "%PDF-1.4\n";
$pdf .= "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";
$pdf .= "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n";
$pdf .= "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\nendobj\n";
$pdf .= "4 0 obj\n<< /Length " . strlen($streamContent) . " >>\nstream\n" . $streamContent . "endstream\nendobj\n";
$pdf .= "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n";
$pdf .= "xref\n0 6\n0000000000 65535 f \ntrailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n0\n%%EOF";

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="vms_report_ist_' . date('Ymd_His') . '.pdf"');
header('Content-Length: ' . strlen($pdf));
header('X-Content-Type-Options: nosniff');
echo $pdf;
exit;
?>