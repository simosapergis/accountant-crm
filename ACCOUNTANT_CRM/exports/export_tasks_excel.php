<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/export_filters.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$search = crm_export_string_filter('search');
$status = crm_export_string_filter('status');
$clientId = crm_export_optional_id('client');
$partnerId = crm_export_optional_id('partner');
$dateRangeType = crm_export_string_filter('date_range_type');
$dateFrom = crm_export_string_filter('date_from');
$dateTo = crm_export_string_filter('date_to');

$conditions = [];
$params = [];

if ($search !== '') {
    $conditions[] = 't.title LIKE ?';
    $params[] = '%' . $search . '%';
}
if ($status !== '') {
    $conditions[] = 't.status = ?';
    $params[] = $status;
}
if ($clientId !== null) {
    $conditions[] = 't.client_id = ?';
    $params[] = $clientId;
}
if ($partnerId !== null) {
    $conditions[] = 't.partner_id = ?';
    $params[] = $partnerId;
}

if ($dateRangeType === 'today') {
    $conditions[] = 't.task_date = CURDATE()';
} elseif ($dateRangeType === 'this_week') {
    $conditions[] = 'YEARWEEK(t.task_date, 1) = YEARWEEK(CURDATE(), 1)';
} elseif ($dateRangeType === 'this_month') {
    $conditions[] = 'MONTH(t.task_date)=MONTH(CURDATE()) AND YEAR(t.task_date)=YEAR(CURDATE())';
} elseif ($dateRangeType === 'prev_month') {
    $conditions[] = 'MONTH(t.task_date)=MONTH(CURDATE() - INTERVAL 1 MONTH) AND YEAR(t.task_date)=YEAR(CURDATE() - INTERVAL 1 MONTH)';
} elseif ($dateRangeType === 'custom' && $dateFrom !== '' && $dateTo !== '') {
    $conditions[] = 't.task_date BETWEEN ? AND ?';
    $params[] = $dateFrom;
    $params[] = $dateTo;
}

$where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
$sql = '
    SELECT t.task_date, t.title, c.name AS client_name, p.fullname AS partner_name,
           t.status, t.fee, t.collected, t.payment_method_label,
           (t.fee - t.collected) AS balance
    FROM tasks t
    JOIN clients c ON c.id = t.client_id
    LEFT JOIN partners p ON p.id = t.partner_id
    ' . $where . '
    ORDER BY t.task_date DESC, t.id DESC
';

$statement = $mysqli->prepare($sql);
$statement->execute($params);
$tasks = $statement->get_result();

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Εργασίες');
$sheet->fromArray(
    ['Ημερομηνία', 'Τίτλος', 'Πελάτης', 'Συνεργάτης', 'Κατάσταση', 'Αμοιβή', 'Είσπραξη', 'Μέσο είσπραξης', 'Υπόλοιπο'],
    null,
    'A1'
);
$sheet->getStyle('A1:I1')->getFont()->setBold(true);

$totalFee = 0.0;
$totalCollected = 0.0;
$rowNumber = 2;

while ($task = $tasks->fetch_assoc()) {
    $sheet->setCellValue('A' . $rowNumber, Date::PHPToExcel(new DateTimeImmutable($task['task_date'])));
    $sheet->getStyle('A' . $rowNumber)->getNumberFormat()->setFormatCode('dd-mm-yyyy');

    foreach ([
        'B' => 'title',
        'C' => 'client_name',
        'D' => 'partner_name',
        'E' => 'status',
        'H' => 'payment_method_label',
    ] as $column => $field) {
        $sheet->setCellValueExplicit($column . $rowNumber, (string)($task[$field] ?? ''), DataType::TYPE_STRING);
    }

    $fee = (float)$task['fee'];
    $collected = (float)$task['collected'];
    $sheet->setCellValue('F' . $rowNumber, $fee);
    $sheet->setCellValue('G' . $rowNumber, $collected);
    $sheet->setCellValue('I' . $rowNumber, $fee - $collected);
    $totalFee += $fee;
    $totalCollected += $collected;
    $rowNumber++;
}

$sheet->mergeCells('A' . $rowNumber . ':E' . $rowNumber);
$sheet->setCellValue('A' . $rowNumber, 'Σύνολα');
$sheet->setCellValue('F' . $rowNumber, $totalFee);
$sheet->setCellValue('G' . $rowNumber, $totalCollected);
$sheet->setCellValue('I' . $rowNumber, $totalFee - $totalCollected);
$sheet->getStyle('A' . $rowNumber . ':I' . $rowNumber)->getFont()->setBold(true);
$sheet->getStyle('F2:G' . $rowNumber)->getNumberFormat()->setFormatCode('#,##0.00');
$sheet->getStyle('I2:I' . $rowNumber)->getNumberFormat()->setFormatCode('#,##0.00');

foreach (range('A', 'I') as $column) {
    $sheet->getColumnDimension($column)->setAutoSize(true);
}
$sheet->freezePane('A2');
$sheet->setAutoFilter('A1:I' . max(1, $rowNumber - 1));

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="tasks_' . date('Ymd_His') . '.xlsx"');
header('Cache-Control: max-age=0');
(new Xlsx($spreadsheet))->save('php://output');
exit;
