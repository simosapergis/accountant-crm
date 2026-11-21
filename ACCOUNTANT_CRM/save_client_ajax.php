<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/client_categories.php';
require_post_method();
require_once "includes/db.php";

// --- Λήψη δεδομένων από modal ---
$name     = trim($_POST['name'] ?? '');
$afm      = trim($_POST['afm'] ?? '');
$category = is_string($_POST['category'] ?? null) ? trim($_POST['category']) : '';
$phone    = trim($_POST['phone'] ?? '');
$email    = trim($_POST['email'] ?? '');

// --- Ασφάλεια: αν δεν υπάρχει όνομα, σταμάτα ---
if ($name === '') {
    exit("<script>alert('Το όνομα είναι υποχρεωτικό');</script>");
}

if (!crm_client_category_is_valid($category)) {
    http_response_code(400);
    exit('Επιλέξτε έγκυρη κατηγορία πελάτη.');
}

// --- Εισαγωγή πελάτη ---
$stmt = $mysqli->prepare("
    INSERT INTO clients (name, afm, category, phone, email)
    VALUES (?,?,?,?,?)
");
$stmt->bind_param("sssss", $name, $afm, $category, $phone, $email);
$stmt->execute();

$newId = $stmt->insert_id;
$nameForJavaScript = json_encode(
    $name,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE
);

// --- ΕΠΙΣΤΡΟΦΗ SCRIPT ΠΡΟΣ ΤΟ task_form.php ---
echo "
<script>
// Προσθήκη στο dropdown
window.parent.addClientToDropdown($newId, $nameForJavaScript);

// Κλείσιμο modal
window.parent.document.querySelector('#addClientModal .btn-close').click();

// Καθαρισμός φόρμας του modal
window.parent.document.getElementById('clientModalForm').reset();
</script>
";
?>
