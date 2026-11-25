<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/client_categories.php';
require_once __DIR__ . '/includes/client_partner.php';
require_once __DIR__ . '/includes/client_sort.php';
$pageTitle = 'Πελάτες';
require_once 'includes/db.php';
require_once 'includes/functions.php';

/* ===================== ΦΙΛΤΡΑ ====================== */
$searchInput = $_GET['search'] ?? '';
$categoryInput = $_GET['category'] ?? '';
$balanceInput = $_GET['balance'] ?? '';
$entityInput = $_GET['entity'] ?? '';
$activeInput = $_GET['is_active'] ?? '';
$vatInput = $_GET['vat'] ?? '';
$vatTypeInput = $_GET['vat_type'] ?? '';
$payrollInput = $_GET['payroll'] ?? '';
$search = is_string($searchInput) ? $searchInput : '';
$category = is_string($categoryInput) ? $categoryInput : '';
$category = crm_client_category_normalize($category);
$balanceF = is_string($balanceInput) ? $balanceInput : ''; // positive / zero / all
[$sort, $direction] = crm_client_sort($_GET['sort'] ?? '', $_GET['dir'] ?? '');
$entity = is_string($entityInput) ? $entityInput : '';
$isActive = is_string($activeInput) ? $activeInput : '';
$vat = is_string($vatInput) ? $vatInput : '';
$vatType = is_string($vatTypeInput) ? $vatTypeInput : '';
$payroll = is_string($payrollInput) ? $payrollInput : '';

$countStmt = $mysqli->prepare(
    'SELECT COALESCE(SUM(category = ?), 0) AS private_count,
            COALESCE(SUM(category IN (?, ?)), 0) AS professional_count,
            COALESCE(SUM(has_professional_profile = 1 AND professional_is_active = 1), 0) AS active_count,
            COALESCE(SUM(has_professional_profile = 1 AND professional_is_active = 0), 0) AS inactive_count
     FROM clients'
);
$countStmt->execute([CRM_CLIENT_PRIVATE_CATEGORY, ...CRM_CLIENT_PROFESSIONAL_CATEGORIES]);
$clientCounts = $countStmt->get_result()->fetch_assoc();

$summaryCards = [
    ['Σύνολο Ιδιωτών', 'private_count', '#0d6efd', ['category' => CRM_CLIENT_PRIVATE_CATEGORY]],
    ['Σύνολο Επαγγελματιών', 'professional_count', '#28a745', ['category' => CRM_CLIENT_PROFESSIONAL_FILTER]],
    ['Ενεργοί', 'active_count', '#198754', ['is_active' => '1']],
    ['Ανενεργοί', 'inactive_count', '#dc3545', ['is_active' => '0']],
];

$partnerInput = $_GET['partner_id'] ?? '';
$partnerId = is_string($partnerInput) && ctype_digit($partnerInput) ? (int)$partnerInput : 0;
$showPartnerBalanceTotal = $partnerId > 0 || $partnerInput === 'none';

$conditions = [];
$params = [];

if ($search !== '') {
    $conditions[] = '(c.name LIKE ? OR c.afm LIKE ? OR c.phone LIKE ? OR c.email LIKE ?)';
    $searchPattern = '%' . $search . '%';
    for ($i = 0; $i < 4; $i++) $params[] = $searchPattern;
}

if ($partnerId > 0) {
    $conditions[] = 'c.partner_id = ?';
    $params[] = $partnerId;
} elseif ($partnerInput === 'none') {
    $conditions[] = 'c.partner_id IS NULL';
}
crm_add_client_category_filter($category, $conditions, $params);
if ($entity === 'private') {
    $conditions[] = 'c.has_professional_profile = 0';
} elseif ($entity === 'professional') {
    $conditions[] = 'c.has_professional_profile = 1';
}
$professionalFiltersApplied = $isActive !== '' || $vat !== '' || $vatType !== '' || $payroll !== '';
if ($professionalFiltersApplied) {
    $conditions[] = 'c.has_professional_profile = 1';
}
if ($isActive === '1' || $isActive === '0') { $conditions[] = 'c.professional_is_active = ?'; $params[] = (int)$isActive; }
if ($vat === 'yes' || $vat === 'no') { $conditions[] = 'c.professional_has_vat = ?'; $params[] = $vat === 'yes' ? 1 : 0; }
if ($vatType !== '' && in_array($vatType, ['Μηνιαίο', 'Τριμηνιαίο'], true)) { $conditions[] = 'c.professional_vat_type = ?'; $params[] = $vatType; }
if ($payroll === 'yes' || $payroll === 'no') { $conditions[] = 'c.professional_has_payroll = ?'; $params[] = $payroll === 'yes' ? 1 : 0; }

/* Βάση query */
$where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
$sql = "
    SELECT c.*,
           (SELECT fullname FROM partners WHERE id = c.partner_id) AS partner_name,
           COALESCE(SUM(t.fee),0) AS total_fees,
           COALESCE(SUM(t.collected),0) AS total_collected,
           COUNT(t.id) AS task_count
    FROM clients c
    LEFT JOIN tasks t ON t.client_id = c.id
    $where
    GROUP BY c.id
";

$sql .= crm_client_order_by($sort, $direction);

$stmt = $mysqli->prepare($sql);
$stmt->execute($params);
$res = $stmt->get_result();

/* Φιλτράρισμα υπολοίπου σε PHP, για απλότητα */
$clients = [];
$filteredBalanceCents = 0;
while ($c = $res->fetch_assoc()) {
    $c['balance'] = $c['total_fees'] - $c['total_collected'];

    if ($balanceF === 'positive' && $c['balance'] <= 0) {
        continue;
    }
    if ($balanceF === 'zero' && $c['balance'] != 0) {
        continue;
    }
    // all -> όλα

    $clients[] = $c;
    if ($showPartnerBalanceTotal) {
        $filteredBalanceCents += (int)round($c['balance'] * 100);
    }
}

$sortableHeaders = [
    'name' => 'Επωνυμία',
    'afm' => 'ΑΦΜ',
    'category' => 'Κατηγορία',
    'phone' => 'Τηλέφωνο',
    'email' => 'Email',
    'partner' => 'Συνεργάτης',
    'active' => 'Ενεργός',
    'start_date' => 'Έναρξη',
    'end_date' => 'Διακοπή',
    'payroll' => 'Μισθοδοσία',
    'fees' => 'Αμοιβές',
    'collected' => 'Εισπράξεις',
    'balance' => 'Υπόλοιπο',
];

require 'includes/header.php';
?>

<style>
@media (min-width: 769px) {
    main > .page-container:has(.clients-page) {
        width: 99%;
        max-width: none;
        box-sizing: border-box;
    }
    .page-container.clients-page {
        max-width: none;
        padding: 0;
    }
}
.clients-page .client-summary {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin: 16px 0;
}
.clients-page .client-summary-card {
    flex: 1;
    min-width: 0;
    padding: 14px;
    border-radius: 10px;
    color: #fff;
    text-align: center;
    text-decoration: none;
    overflow-wrap: anywhere;
}
.clients-page .client-summary-card:hover { filter: brightness(.92); }
.clients-page .client-summary-card:focus-visible {
    outline: 3px solid #005fcc;
    outline-offset: 3px;
}
.clients-page .client-summary-count {
    display: block;
    margin-top: 4px;
    font-size: 26px;
    font-weight: 700;
}
.clients-page .clients-actions {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    margin: 0 0 16px;
}
.clients-page .clients-action-downloads { display: flex; flex-wrap: wrap; gap: 10px; }
.clients-page .clients-action-downloads .client-transfer-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 40px;
    padding: 8px 16px;
    border: 0;
    border-radius: 9px;
    color: #fff;
    font-size: 14px;
    font-weight: 600;
    text-decoration: none;
}
.clients-page .client-transfer-import { background: #ff9f1c; }
.clients-page .client-transfer-excel { background: #28a745; }
.clients-page .client-transfer-pdf { background: #dc3545; }
.clients-page .client-transfer-btn:hover { filter: brightness(.92); }
.clients-page .client-transfer-btn:focus-visible { outline: 3px solid #005fcc; outline-offset: 3px; }
.clients-page .clients-actions > a {
    min-height: 42px;
    padding: 0 16px;
    border-radius: 9px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
    font-weight: 600;
    text-decoration: none;
}
.clients-page .clients-actions > a:hover { filter: brightness(.95); }
.clients-page .clients-actions > a:focus-visible { outline: 3px solid #005fcc; outline-offset: 2px; }
@media (max-width: 600px) {
    .clients-page .clients-actions { display: grid; grid-template-columns: 1fr 1fr; }
    .clients-page .clients-actions > a { width: 100%; }
}
@media (min-width: 901px) {
    .clients-page .filters-row {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 10px;
        align-items: center;
    }
}
.clients-page .client-balance-total {
    display: none;
    flex-wrap: wrap;
    justify-content: flex-end;
    align-items: baseline;
    gap: 4px 12px;
    margin: 28px 0 20px;
    padding: 12px 0;
    border-top: 2px solid #64748b;
    color: #0f172a;
    font-size: 20px;
}
.clients-page .client-balance-total strong {
    white-space: nowrap;
}
.clients-page .desktop-table table {
    table-layout: fixed;
    width: 100%;
    min-width: 1200px;
}
.clients-page .desktop-table th,
.clients-page .desktop-table td {
    width: calc(100% / 14);
    max-width: calc(100% / 14);
    white-space: normal;
    overflow-wrap: break-word;
    padding-left: 5px;
    padding-right: 5px;
}
.clients-page .desktop-table th {
    white-space: nowrap;
    overflow-wrap: normal;
}
.clients-page .client-sort-link {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    max-width: 100%;
    color: inherit;
    font-size: 12px;
    text-decoration: none;
    white-space: normal;
}
.clients-page .client-sort-label {
    min-width: 0;
    overflow-wrap: anywhere;
}
.clients-page .client-sort-arrow {
    flex: none;
    color: #475569;
}
.clients-page th[aria-sort] .client-sort-arrow {
    color: #0056b3;
}
.clients-page .client-sort-link:hover .client-sort-label {
    text-decoration: underline;
}
.clients-page .desktop-table .client-balance-spacer td {
    height: 8px;
    padding: 0;
    border: 0;
}
.clients-page .desktop-table .client-balance-footer tr:last-child > * {
    padding-top: 12px;
    border-top: 2px solid #64748b;
    border-bottom: 0;
    width: auto;
    max-width: none;
    color: #0f172a;
    font-size: 20px;
    white-space: nowrap;
}
.clients-page .desktop-table .client-balance-footer th {
    padding-right: 12px;
    text-align: right;
}
.clients-page .filters-row input,
.clients-page .filters-row select,
.clients-page .filters-row button {
    width: 100%;
    min-width: 0;
}
.clients-page .client-filter-actions {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    gap: 8px;
    width: 100%;
    min-width: 0;
}
.clients-page .client-filter-actions button {
    min-width: 44px;
}
.clients-page .clear-client-filters {
    display: flex;
    align-items: center;
    justify-content: center;
    box-sizing: border-box;
    border: 1px solid #d5d9df;
    background: #fff;
    color: #334155;
    padding-inline: 4px;
    text-align: center;
    text-decoration: none;
}
.clients-page .clear-client-filters:hover { background: #f1f5f9; }
.clients-page .clear-client-filters:focus-visible {
    outline: 3px solid #005fcc;
    outline-offset: 2px;
}
@media (max-width: 768px) {
    .desktop-table { display:none; }
    .mobile-cards { display:block; }
}
@media (min-width: 769px) {
    .desktop-table { display:block; }
    .mobile-cards { display:none; }
}

.mobile-card {
    background:#ffffff;
    border-radius:12px;
    padding:10px 12px;
    margin-bottom:10px;
    box-shadow:0 1px 4px rgba(15,23,42,0.10);
    font-size:13px;
}
.mobile-card-header {
    display:flex;
    justify-content:space-between;
    align-items:center;
    margin-bottom:4px;
}
.mobile-card-title {
    font-weight:600;
}
.mobile-card-row {
    display:flex;
    justify-content:space-between;
    margin-top:2px;
}
.mobile-card-label {
    color:#6b7280;
    margin-right:4px;
}
.mobile-card-amounts {
    margin-top:6px;
    border-top:1px dashed #e5e7eb;
    padding-top:6px;
    display:flex;
    flex-wrap:wrap;
    row-gap:2px;
}
.mobile-card-amounts span {
    margin-right:10px;
}
.mobile-card-actions {
    margin-top:8px;
    text-align:right;
}
@media (max-width: 768px) {
    .mobile-card-actions .btn {
        padding:4px 8px;
        font-size:12px;
    }
}

/* Client cards share the same readable layout on mobile and wide screens. */
.clients-page .mobile-card {
    border: 1px solid #e2e6ec;
    padding: 20px;
    margin: 0;
    display: flex;
    flex-direction: column;
    gap: 10px;
    min-width: 0;
    font-size: 14px;
}
.clients-page .mobile-card-header { display: block; margin: 0 0 6px; }
.clients-page .mobile-card-title { font-size: 18px; line-height: 1.4; overflow-wrap: anywhere; margin-bottom: 6px; }
.clients-page .mobile-card-row { gap: 12px; margin: 0; line-height: 1.5; }
.clients-page .mobile-card-row > :last-child { min-width: 0; text-align: right; overflow-wrap: anywhere; }
.clients-page .mobile-card-label { flex-shrink: 0; }
.clients-page .mobile-card-amounts {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
    background: #f3f6fa;
    border: 0;
    border-radius: 8px;
    padding: 12px;
    margin-top: auto;
}
.clients-page .mobile-card-amounts span { margin: 0; overflow-wrap: anywhere; }
.clients-page .mobile-card-amounts span:nth-child(1) { text-align: left; }
.clients-page .mobile-card-amounts span:nth-child(2) { text-align: center; }
.clients-page .mobile-card-amounts span:nth-child(3) { text-align: right; }
.clients-page .mobile-card-amounts strong { display: block; font-size: 12px; color: #536174; margin-bottom: 5px; }
.clients-page .mobile-card-actions { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; margin-top: 4px; }
.clients-page .mobile-card-actions form { min-width: 0; margin: 0; }
.clients-page .mobile-card-actions .btn { width: 100%; min-width: 0; min-height: 44px; height: 100%; display: inline-flex; align-items: center; justify-content: center; padding: 8px 4px; font-size: 14px; white-space: normal; overflow-wrap: anywhere; }
@media (max-width: 1299.98px) {
    .clients-page .client-balance-total { display: flex; }
}
@media (max-width: 768px) {
    .clients-page .mobile-cards { display: grid; gap: 16px; }
}
@media (min-width: 769px) and (max-width: 1299.98px) {
    .clients-page .desktop-table { display: none; }
    .clients-page .mobile-cards { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; }
}
</style>

<div class="page-container clients-page">

    <div class="new-task-top clients-actions" aria-label="Ενέργειες πελατών">
        <div class="clients-action-downloads">
        <a href="imports/import_active_professionals.php" class="client-transfer-btn client-transfer-import"><span aria-hidden="true">⬆</span> Εισαγωγή από Excel</a>
        <a href="exports/export_clients_excel.php?<?= htmlspecialchars(http_build_query($_GET), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" class="client-transfer-btn client-transfer-excel" title="Λήψη λίστας πελατών σε Excel"><span aria-hidden="true">⬇</span> Εξαγωγή Excel</a>
        <a href="exports/export_clients_pdf.php?<?= htmlspecialchars(http_build_query($_GET), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" class="client-transfer-btn client-transfer-pdf" title="Λήψη λίστας πελατών σε PDF"><span aria-hidden="true">⬇</span> Εξαγωγή PDF</a>
        </div>
        <a href="client_form.php" class="new-task-btn">+ Νέος Πελάτης</a>
    </div>

    <div class="stats-grid client-summary">
        <?php foreach ($summaryCards as [$label, $countKey, $color, $filters]): ?>
            <a class="client-summary-card"
               href="?<?= htmlspecialchars(http_build_query($filters), ENT_QUOTES, 'UTF-8') ?>"
               style="background:<?= $color ?>">
                <strong><?= $label ?></strong>
                <span class="client-summary-count"><?= (int)$clientCounts[$countKey] ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- ΦΙΛΤΡΑ ΠΕΛΑΤΩΝ ΚΑΙ ΕΠΑΓΓΕΛΜΑΤΙΩΝ -->
    <form method="get">
    <?php if (isset($_GET['sort'])): ?>
        <input type="hidden" name="sort" value="<?= htmlspecialchars($sort) ?>">
        <input type="hidden" name="dir" value="<?= $direction ?>">
    <?php endif; ?>
    <div class="filters-container">
        <div class="filters-row">

            <input type="text" name="search" placeholder="Αναζήτηση..."
                   value="<?= htmlspecialchars($search) ?>">

            <select name="category">
                <option value="">Κατηγορία</option>
                <?php foreach (crm_client_categories() as $categoryOption): ?>
                    <option value="<?= htmlspecialchars($categoryOption, ENT_QUOTES, 'UTF-8') ?>" <?= ($category) === $categoryOption ? 'selected' : '' ?>><?= htmlspecialchars($categoryOption, ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
                <option value="<?= CRM_CLIENT_PROFESSIONAL_FILTER ?>" <?= $category === CRM_CLIENT_PROFESSIONAL_FILTER ? 'selected' : '' ?>>Επαγγελματίες</option>
            </select>


            <select name="partner_id">
                <option value="">Συνεργάτης</option>
                <option value="none" <?= $partnerInput === 'none' ? 'selected' : '' ?>>Χωρίς συνεργάτη</option>
                <?php foreach (crm_client_partner_options($mysqli) as $partnerIdOption => $partnerName): ?>
                    <option value="<?= (int)$partnerIdOption ?>" <?= $partnerId === (int)$partnerIdOption ? 'selected' : '' ?>>
                        <?= htmlspecialchars($partnerName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="is_active"><option value="">Κατάσταση πελάτη</option><option value="1" <?= $isActive==='1' ? 'selected' : '' ?>>Ενεργός</option><option value="0" <?= $isActive==='0' ? 'selected' : '' ?>>Ανενεργός</option></select>
            <select name="vat"><option value="">ΦΠΑ</option><option value="yes" <?= $vat==='yes' ? 'selected' : '' ?>>Με ΦΠΑ</option><option value="no" <?= $vat==='no' ? 'selected' : '' ?>>Χωρίς ΦΠΑ</option></select>
            <select name="vat_type"><option value="">Τύπος ΦΠΑ</option><option value="Μηνιαίο" <?= $vatType==='Μηνιαίο' ? 'selected' : '' ?>>Μηνιαίο</option><option value="Τριμηνιαίο" <?= $vatType==='Τριμηνιαίο' ? 'selected' : '' ?>>Τριμηνιαίο</option></select>
            <select name="payroll"><option value="">Μισθοδοσία</option><option value="yes" <?= $payroll==='yes' ? 'selected' : '' ?>>Με μισθοδοσία</option><option value="no" <?= $payroll==='no' ? 'selected' : '' ?>>Χωρίς μισθοδοσία</option></select>

            <select name="balance">
                <option value="">Υπόλοιπο</option>
                <option value="positive" <?= $balanceF==='positive' ? 'selected' : '' ?>>Με Υπόλοιπο</option>
                <option value="zero"     <?= $balanceF==='zero'     ? 'selected' : '' ?>>Μηδενικό</option>
                <option value="all"      <?= $balanceF==='all'      ? 'selected' : '' ?>>Όλοι</option>
            </select>

            <div class="client-filter-actions">
                <a class="filter-btn clear-client-filters" href="clients.php">Καθαρισμός φίλτρων</a>
                <button class="filter-btn" type="submit" aria-label="Αναζήτηση">🔍</button>
            </div>
        </div>
    </div>
    </form>

    <!-- ΠΙΝΑΚΑΣ DESKTOP -->
    <div class="table-wrapper desktop-table">
        <table>
            <thead>
                <tr>
                    <?php foreach ($sortableHeaders as $field => $label): ?>
                        <?php
                        $isSorted = $sort === $field;
                        $nextDirection = $isSorted && $direction === 'asc' ? 'desc' : 'asc';
                        $sortQuery = http_build_query(array_replace($_GET, ['sort' => $field, 'dir' => $nextDirection]));
                        $sortArrow = $isSorted ? ($direction === 'asc' ? '↑' : '↓') : '↕';
                        ?>
                        <th scope="col"<?= $isSorted ? ($direction === 'asc' ? ' aria-sort="ascending"' : ' aria-sort="descending"') : '' ?>>
                            <a class="client-sort-link" href="?<?= htmlspecialchars($sortQuery, ENT_QUOTES, 'UTF-8') ?>"
                               aria-label="<?= $nextDirection === 'asc' ? 'Αύξουσα ταξινόμηση' : 'Φθίνουσα ταξινόμηση' ?> κατά <?= $label ?>">
                                <span class="client-sort-label"><?= $label ?></span>
                                <span class="client-sort-arrow" aria-hidden="true"><?= $sortArrow ?></span>
                            </a>
                        </th>
                    <?php endforeach; ?>
                    <th scope="col">Ενέργειες</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($clients as $c): ?>
                <tr>
                    <td><?= htmlspecialchars($c['name']) ?></td>
                    <td><?= htmlspecialchars((string)($c['afm'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars((string)($c['category'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars((string)($c['phone'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars((string)($c['email'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($c['partner_name'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                    <td><?= !empty($c['has_professional_profile']) ? (!empty($c['professional_is_active']) ? 'Ναι' : 'Όχι') : '—' ?></td>
                    <td><?= htmlspecialchars(greekDateFromDb($c['professional_start_date'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td><td><?= htmlspecialchars(greekDateFromDb($c['professional_end_date'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                    <td><?= !empty($c['has_professional_profile']) ? (!empty($c['professional_has_payroll']) ? 'Ναι' : 'Όχι') : '—' ?></td>
                    <td><?= formatMoney($c['total_fees']) ?></td>
                    <td><?= formatMoney($c['total_collected']) ?></td>
                    <td><?= formatMoney($c['balance']) ?></td>
                    <td class="task-actions">
                <a class="icon-btn blue" href="client_form.php?id=<?= $c['id'] ?>">✏️</a>
                
                <a class="icon-btn gray" href="tasks.php?client=<?= $c['id'] ?>">📄</a>
                <form method="post" action="client_form.php" style="display:inline;">
                    <?= csrf_field() ?>
                    <button class="icon-btn red" type="submit" name="delete_client" value="<?= (int)$c['id'] ?>"
                            onclick="return confirm('Διαγραφή πελάτη;');">🗑</button>
                </form>
            </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <?php if ($showPartnerBalanceTotal): ?>
                <tfoot class="client-balance-footer">
                    <tr class="client-balance-spacer" aria-hidden="true"><td colspan="14"></td></tr>
                    <tr>
                        <th scope="row" colspan="12">Σύνολο υπολοίπου</th>
                        <td colspan="2"><strong><?= formatMoney($filteredBalanceCents / 100) ?></strong></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>

    <!-- MOBILE CARDS -->
    <div class="mobile-cards">
        <?php foreach ($clients as $c): ?>
            <div class="mobile-card">
                <div class="mobile-card-header">
                    <div class="mobile-card-title"><?= htmlspecialchars($c['name']) ?></div>
                    <?php if ($c['afm']): ?>
                        <div style="font-size:12px;color:#6b7280;">ΑΦΜ: <?= htmlspecialchars($c['afm']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="mobile-card-row">
                    <span class="mobile-card-label">Κατηγορία:</span>
                    <span><?= htmlspecialchars($c['category']) ?></span>
                </div>

                <?php if ($c['phone']): ?>
                <div class="mobile-card-row">
                    <span class="mobile-card-label">Τηλέφωνο:</span>
                    <span><?= htmlspecialchars($c['phone']) ?></span>
                </div>
                <?php endif; ?>

                <?php if ($c['email']): ?>
                <div class="mobile-card-row">
                    <span class="mobile-card-label">Email:</span>
                    <span><?= htmlspecialchars($c['email']) ?></span>
                </div>
                <?php endif; ?>

                <?php if ($c['partner_name'] !== null): ?>
                <div class="mobile-card-row">
                    <span class="mobile-card-label">Συνεργάτης</span>
                    <span><?= htmlspecialchars($c['partner_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                </div>
                <?php endif; ?>

                <?php if (!empty($c['has_professional_profile'])): ?>
                <div class="mobile-card-row"><span class="mobile-card-label">Κατάσταση:</span><strong><?= !empty($c['professional_is_active']) ? 'Ενεργός' : 'Ανενεργός' ?></strong></div>
                <div class="mobile-card-row"><span class="mobile-card-label">Έναρξη:</span><span><?= htmlspecialchars(greekDateFromDb($c['professional_start_date'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span></div>
                <div class="mobile-card-row"><span class="mobile-card-label">Διακοπή:</span><span><?= htmlspecialchars(greekDateFromDb($c['professional_end_date'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span></div>
                <div class="mobile-card-row"><span class="mobile-card-label">Μισθοδοσία:</span><span><?= !empty($c['professional_has_payroll']) ? 'Ναι' : 'Όχι' ?></span></div>
                <?php endif; ?>

                <div class="mobile-card-amounts">
                    <span><strong>Αμοιβές:</strong> <?= formatMoney($c['total_fees']) ?></span>
                    <span><strong>Εισπράξεις:</strong> <?= formatMoney($c['total_collected']) ?></span>
                    <span><strong>Υπόλοιπο:</strong> <?= formatMoney($c['balance']) ?></span>
                </div>

                <div class="mobile-card-actions">
                    <a href="client_form.php?id=<?= $c['id'] ?>" class="btn btn-secondary">Επεξεργασία</a>
                    <a href="tasks.php?client=<?= $c['id'] ?>" class="btn btn-warning">Εργασίες</a>
                    <form method="post" action="client_form.php">
                        <?= csrf_field() ?>
                        <button class="btn btn-secondary" type="submit" name="delete_client" value="<?= (int)$c['id'] ?>" onclick="return confirm('Διαγραφή πελάτη;');">Διαγραφή</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($showPartnerBalanceTotal): ?>
        <div class="client-balance-total">
            <span>Σύνολο υπολοίπου</span>
            <strong><?= formatMoney($filteredBalanceCents / 100) ?></strong>
        </div>
    <?php endif; ?>

</div>

<?php require 'includes/footer.php'; ?>
