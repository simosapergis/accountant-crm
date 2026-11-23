<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/client_categories.php';
if (isset($_GET['delete'])) {
    require_once __DIR__ . '/includes/csrf.php';
    require_post_method();
}
require_once 'includes/db.php';

$id = $_GET['id'] ?? null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_client'])) {
    $deleteId = (int)$_POST['delete_client'];
    $recurrenceUse = $mysqli->prepare('SELECT 1 FROM recurring_task_rules WHERE client_id=? LIMIT 1');
    $recurrenceUse->bind_param('i', $deleteId);
    $recurrenceUse->execute();
    if ($recurrenceUse->get_result()->num_rows > 0) {
        header('Location: client_form.php?id=' . $deleteId . '&delete_error=recurrence');
        exit;
    }
    $stmt = $mysqli->prepare('DELETE FROM clients WHERE id = ?');
    $stmt->bind_param('i', $deleteId);
    $stmt->execute();
    header('Location: clients.php');
    exit;
}

$client = [
    'name' => '',
    'afm' => '',
    'category' => 'Ιδιώτης',
    'phone' => '',
    'email' => '',
    'has_professional_profile' => 0, 'professional_is_active' => 1,
    'professional_start_date' => '', 'professional_end_date' => '', 'professional_has_vat' => 0,
    'professional_vat_type' => '', 'professional_has_payroll' => 0
];
$saveError = ($_GET['delete_error'] ?? '') === 'recurrence'
    ? 'Ο πελάτης δεν μπορεί να διαγραφεί επειδή συνδέεται με ενεργό ή ιστορικό κανόνα επανάληψης.'
    : '';

if ($id) {
    $stmt = $mysqli->prepare("SELECT * FROM clients WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $client = $stmt->get_result()->fetch_assoc();
}

require_once __DIR__ . '/includes/client_partner.php';
$clientPartnerOptions = crm_client_partner_options($mysqli);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $partnerInput = $_POST['partner_id'] ?? '';
    $partnerId = null;
    if (!crm_client_partner_is_valid($partnerInput, $clientPartnerOptions)) {
        $saveError = 'Επιλέξτε έγκυρο συνεργάτη.';
    } elseif ($partnerInput !== '') {
        $partnerId = (int)$partnerInput;
    }
    $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
    $client = [
        'partner_id' => $partnerId,
        'name' => trim($_POST['name'] ?? ''),
        'afm' => trim($_POST['afm'] ?? ''),
        'category' => is_string($_POST['category'] ?? null) ? trim($_POST['category']) : '',
        'phone' => trim($_POST['phone'] ?? ''),
        'email' => trim($_POST['email'] ?? ''),
        'has_professional_profile' => isset($_POST['has_professional_profile']) ? 1 : 0,
        'professional_is_active' => isset($_POST['professional_is_active']) ? 1 : 0,
        'professional_start_date' => ($_POST['professional_start_date'] ?? '') ?: null,
        'professional_end_date' => ($_POST['professional_end_date'] ?? '') ?: null,
        'professional_has_vat' => isset($_POST['professional_has_vat']) ? 1 : 0,
        'professional_vat_type' => (string)($_POST['professional_vat_type'] ?? '') ?: null,
        'professional_has_payroll' => isset($_POST['professional_has_payroll']) ? 1 : 0
    ];

    if (!crm_client_category_is_valid($client['category'])) {
        $saveError = 'Επιλέξτε έγκυρη κατηγορία πελάτη.';
    }

    if ($client['has_professional_profile'] && !in_array($client['professional_vat_type'] ?? '', ['', 'Μηνιαίο', 'Τριμηνιαίο'], true)) {
        $saveError = 'Επιλέξτε έγκυρο τύπο ΦΠΑ.';
    }

    try {
        if ($saveError !== '') {
            throw new RuntimeException('Invalid professional profile');
        }
        if ($id) {
            $stmt = $mysqli->prepare(
                'UPDATE clients SET name=?, afm=?, category=?, phone=?, email=?, has_professional_profile=?, professional_is_active=?, professional_start_date=?, professional_end_date=?, professional_has_vat=?, professional_vat_type=?, professional_has_payroll=?, partner_id=? WHERE id=?'
            );
            $stmt->bind_param(
                'sssssiissisiii', $client['name'], $client['afm'], $client['category'],
                $client['phone'], $client['email'], $client['has_professional_profile'],
                $client['professional_is_active'], $client['professional_start_date'], $client['professional_end_date'],
                $client['professional_has_vat'], $client['professional_vat_type'], $client['professional_has_payroll'], $partnerId, $id
            );
        } else {
            $stmt = $mysqli->prepare(
                'INSERT INTO clients (name, afm, category, phone, email, has_professional_profile, professional_is_active, professional_start_date, professional_end_date, professional_has_vat, professional_vat_type, professional_has_payroll, partner_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            $stmt->bind_param(
                'sssssiissisii', $client['name'], $client['afm'], $client['category'], $client['phone'], $client['email'],
                $client['has_professional_profile'], $client['professional_is_active'],
                $client['professional_start_date'], $client['professional_end_date'], $client['professional_has_vat'],
                $client['professional_vat_type'], $client['professional_has_payroll'], $partnerId
            );
        }

        if (!$stmt->execute()) {
            throw new mysqli_sql_exception($stmt->error, $stmt->errno);
        }

        header('Location: clients.php');
        exit;
    } catch (Throwable $exception) {
        if ($saveError === '') {
            error_log('Client save failed: ' . $exception->getMessage());
            $saveError = 'Η αποθήκευση απέτυχε. Δοκιμάστε ξανά.';
        }
    }
}

$pageTitle = $id ? 'Επεξεργασία Πελάτη' : 'Νέος Πελάτης';
require 'includes/header.php';
?>

<form method="post" class="client-editor">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= htmlspecialchars((string)$id, ENT_QUOTES, 'UTF-8') ?>">
    <div class="form-card">
        <?php if ($saveError): ?>
            <div role="alert" style="margin-bottom:16px;padding:12px;border-radius:6px;background:#f8d7da;color:#842029;">
                <?= htmlspecialchars($saveError) ?>
            </div>
        <?php endif; ?>
        <div class="form-row">
            <div class="form-group">
                <label for="client-name">Επωνυμία</label>
                <input id="client-name" type="text" name="name" value="<?= htmlspecialchars($client['name']) ?>" required>
            </div>
            <div class="form-group">
                <label for="client-afm">ΑΦΜ</label>
                <input id="client-afm" type="text" name="afm" value="<?= htmlspecialchars($client['afm'] ?? '') ?>">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="client-category">Κατηγορία</label>
                <select id="client-category" name="category">
                <?php foreach (crm_client_categories() as $categoryOption): ?>
                    <option value="<?= htmlspecialchars($categoryOption, ENT_QUOTES, 'UTF-8') ?>" <?= ($client['category']) === $categoryOption ? 'selected' : '' ?>><?= htmlspecialchars($categoryOption, ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="client-phone">Τηλέφωνο</label>
                <input id="client-phone" type="text" name="phone" value="<?= htmlspecialchars($client['phone'] ?? '') ?>">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="client-email">Email</label>
                <input id="client-email" type="email" name="email" value="<?= htmlspecialchars($client['email'] ?? '') ?>">
            </div>
            <div class="form-group">
                <?php $selectedClientPartner = $client['partner_id'] ?? null; ?>
                <?php require __DIR__ . '/includes/client_partner_field.php'; ?>
            </div>
        </div>

        <fieldset class="client-professional-fields">
            <legend>Επαγγελματικά στοιχεία</legend>
            <div class="client-professional-inputs">
                <div class="form-group"><label for="professional-start">Έναρξη</label><input id="professional-start" type="date" name="professional_start_date" value="<?= htmlspecialchars((string)($client['professional_start_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"></div>
                <div class="form-group"><label for="professional-end">Διακοπή</label><input id="professional-end" type="date" name="professional_end_date" value="<?= htmlspecialchars((string)($client['professional_end_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"></div>
                <div class="form-group"><label for="professional-vat-type">Τύπος ΦΠΑ</label><select id="professional-vat-type" name="professional_vat_type"><option value="">—</option><option value="Μηνιαίο" <?= ($client['professional_vat_type'] ?? '') === 'Μηνιαίο' ? 'selected' : '' ?>>Μηνιαίο</option><option value="Τριμηνιαίο" <?= ($client['professional_vat_type'] ?? '') === 'Τριμηνιαίο' ? 'selected' : '' ?>>Τριμηνιαίο</option></select></div>
            </div>
            <div class="client-professional-checkboxes">
                <label class="client-checkbox"><input type="checkbox" name="professional_has_vat" value="1" <?= !empty($client['professional_has_vat']) ? 'checked' : '' ?>> ΦΠΑ</label>
                <label class="client-checkbox"><input type="checkbox" name="has_professional_profile" value="1" <?= !empty($client['has_professional_profile']) ? 'checked' : '' ?>> Επαγγελματικό προφίλ</label>
                <label class="client-checkbox"><input type="checkbox" name="professional_has_payroll" value="1" <?= !empty($client['professional_has_payroll']) ? 'checked' : '' ?>> Μισθοδοσία</label>
                <label class="client-checkbox"><input type="checkbox" name="professional_is_active" value="1" <?= !empty($client['professional_is_active']) ? 'checked' : '' ?>> Ενεργός</label>
            </div>
        </fieldset>

        <div class="form-actions">
            <a href="clients.php" class="btn btn-secondary">Άκυρο</a>
            <?php if ($id): ?>
                <button type="submit" name="delete_client" value="<?= (int)$id ?>" class="btn btn-danger"
                        onclick="return confirm('Διαγραφή πελάτη;')">Διαγραφή</button>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary">Αποθήκευση</button>
        </div>
    </div>
</form>

<?php require 'includes/footer.php'; ?>
