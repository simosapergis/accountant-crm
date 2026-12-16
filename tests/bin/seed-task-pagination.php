<?php
declare(strict_types=1);

require __DIR__ . '/assert-test-db.php';

$fixture = $mysqli->prepare(
    'INSERT INTO tasks (id, task_date, title, client_id, status, fee, collected)
     VALUES (?, ?, ?, ?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE task_date = VALUES(task_date), title = VALUES(title),
        client_id = VALUES(client_id), status = VALUES(status), fee = VALUES(fee),
        collected = VALUES(collected)'
);
$clientId = 910001;
if (!$mysqli->execute_query('SELECT id FROM clients WHERE id = ?', [$clientId])->fetch_row()) {
    fwrite(STDERR, "Seed the standard W01 fixtures before the task pagination fixtures.\n");
    exit(2);
}

$mysqli->begin_transaction();
for ($number = 1; $number <= 53; $number++) {
    $balance = $number >= 50 ? 100 : $number;
    $fixture->execute([
        911000 + $number,
        '2026-11-17',
        sprintf('Pagination fixture #%02d', $number),
        $clientId,
        $number === 53 ? 'Ολοκληρωμένη' : 'Σε εξέλιξη',
        150,
        150 - $balance,
    ]);
}
$mysqli->commit();
fwrite(STDOUT, "Seeded fictional task pagination fixtures.\n");
