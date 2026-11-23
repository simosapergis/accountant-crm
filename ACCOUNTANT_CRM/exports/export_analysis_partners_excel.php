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

$partnerId = crm_export_optional_id('partner_id');
$partnerName = 'Όλοι οι συνεργάτες';
$where = '';

if ($partnerId !== null) {
    $where = ' WHERE t.partner_id = ? ';
    $partnerStatement = $mysqli->prepare('SELECT fullname FROM partners WHERE id = ?');
    $partnerStatement->execute([$partnerId]);
    $partner = $partnerStatement->get_result()->fetch_assoc();
    if ($partner) {
        $partnerName = $partner['fullname'];
    }
}

$statement = $mysqli->prepare(
    'SELECT t.task_date, t.title, c.name AS client_name, t.status, t.fee, t.collected, ' .
    't.payment_method_label, (t.fee - t.collected) AS balance ' .
    'FROM tasks t JOIN clients c ON c.id = t.client_id ' . $where .
    'ORDER BY t.task_date DESC'
);
$statement->execute($partnerId !== null ? [$partnerId] : []);
$tasks = $statement->get_result();

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Ανάλυση Συνεργάτη');
$sheet->mergeCells('A1:H1');
$sheet->setCellValue('A1', 'Ανάλυση Συνεργάτη: ' . $partnerName);
$sheet->getStyle('A1')->getFont()->setBold(true);
$sheet->fromArray(
    ['Ημερομηνία', 'Τίτλος', 'Πελάτης', 'Κατάσταση', 'Αμοιβή', 'Είσπραξη', 'Μέσο είσπραξης', 'Υπόλοιπο'],
    null,
    'A2'
);
$sheet->getStyle('A2:H2')->getFont()->setBold(true);

$totalFee = 0.0;
$totalCollected = 0.0;
$rowNumber = 3;

while ($task = $tasks->fetch_assoc()) {
    $sheet->setCellValue('A' . $rowNumber, Date::PHPToExcel(new DateTimeImmutable($task['task_date'])));
    $sheet->getStyle('A' . $rowNumber)->getNumberFormat()->setFormatCode('dd-mm-yyyy');

    foreach ([
        'B' => 'title',
        'C' => 'client_name',
        'D' => 'status',
        'G' => 'payment_method_label',
    ] as $column => $field) {
        $sheet->setCellValueExplicit($column . $rowNumber, (string)($task[$field] ?? ''), DataType::TYPE_STRING);
    }

    $fee = (float)$task['fee'];
    $collected = (float)$task['collected'];
    $balance = $fee - $collected;
    $sheet->setCellValue('E' . $rowNumber, $fee);
    $sheet->setCellValue('F' . $rowNumber, $collected);
    $sheet->setCellValue('H' . $rowNumber, $balance);

    $totalFee += $fee;
    $totalCollected += $collected;
    $rowNumber++;
}

$sheet->mergeCells('A' . $rowNumber . ':D' . $rowNumber);
$sheet->setCellValue('A' . $rowNumber, 'Σύνολα');
$sheet->setCellValue('E' . $rowNumber, $totalFee);
$sheet->setCellValue('F' . $rowNumber, $totalCollected);
$sheet->setCellValue('H' . $rowNumber, $totalFee - $totalCollected);
$sheet->getStyle('A' . $rowNumber . ':H' . $rowNumber)->getFont()->setBold(true);
$sheet->getStyle('E3:F' . $rowNumber)->getNumberFormat()->setFormatCode('#,##0.00');
$sheet->getStyle('H3:H' . $rowNumber)->getNumberFormat()->setFormatCode('#,##0.00');

foreach (range('A', 'H') as $column) {
    $sheet->getColumnDimension($column)->setAutoSize(true);
}
$sheet->freezePane('A3');
$sheet->setAutoFilter('A2:H' . max(2, $rowNumber - 1));

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="analysis_partners_' . date('Ymd_His') . '.xlsx"');
header('Cache-Control: max-age=0');
(new Xlsx($spreadsheet))->save('php://output');
exit;
