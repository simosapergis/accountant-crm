<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

if (!CRM_TEST_DB_SAFE || getenv('DB_NAME') !== CRM_TEST_DATABASE || getenv('DB_USER') === 'root') {
    fwrite(STDERR, "Refusing to seed the mobile recurrence fixture outside the isolated test database.\n");
    exit(2);
}

$db = new mysqli(getenv('DB_HOST'), getenv('DB_USER'), getenv('DB_PASSWORD'), getenv('DB_NAME'));
if ($db->connect_error || $db->query('SELECT DATABASE()')->fetch_row()[0] !== CRM_TEST_DATABASE) {
    fwrite(STDERR, "Cannot seed fixture: configured MariaDB target could not be verified.\n");
    exit(2);
}

$clientId = 910001;
$client = $db->prepare('SELECT id FROM clients WHERE id=?');
$client->bind_param('i', $clientId);
$client->execute();
if (!$client->get_result()->fetch_row()) {
    fwrite(STDERR, "Seed the standard W01 fixtures before the mobile recurrence fixture.\n");
    exit(2);
}

$existing = $db->prepare('SELECT id FROM recurring_task_rules WHERE client_id=? AND title=? LIMIT 1');
$rule = $db->prepare(
    'INSERT INTO recurring_task_rules (source_task_id,client_id,title,partner_id,notes,day_of_month,start_month,fee,state) ' .
    'VALUES (NULL,?,?,?,?,?,?,?,?)'
);
$version = $db->prepare(
    'INSERT INTO recurring_task_rule_versions (rule_id,effective_month,day_of_month,client_id,title,partner_id,notes,fee) ' .
    'VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
);
$partnerId = null;
$notes = 'Fictional mobile layout and desktop sorting fixtures';
$state = 'active';
$db->begin_transaction();
foreach ([
    ['W01 Mobile Recurring Filing', 15, '2026-12-01', '125.50'],
    ['W01 Mobile Recurring Fee Check', 2, '2027-01-01', '9.00'],
] as [$title, $day, $startMonth, $fee]) {
    $existing->bind_param('is', $clientId, $title);
    $existing->execute();
    if ($existing->get_result()->fetch_row()) {
        continue;
    }

    $rule->bind_param('isisisss', $clientId, $title, $partnerId, $notes, $day, $startMonth, $fee, $state);
    $rule->execute();
    $ruleId = $db->insert_id;

    $version->bind_param('isiisiss', $ruleId, $startMonth, $day, $clientId, $title, $partnerId, $notes, $fee);
    $version->execute();
}
$db->commit();

fwrite(STDOUT, "Seeded fictional W01 recurrence browser fixtures.\n");
