<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/client_categories.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/vendor/autoload.php'; // PhpSpreadsheet

use PhpOffice\PhpSpreadsheet\IOFactory;

$pageTitle = "Εισαγωγή Επαγγελματιών και Πελατών";

$message = "";
$errors = [];
$inserted = 0;

function importIniSizeBytes(string $value): int
{
    if (!preg_match('/^\s*(\d+)\s*([KMG]?)\s*$/i', $value, $matches)) {
        return PHP_INT_MAX;
    }

    $size = (int)$matches[1];
    $multiplier = match (strtoupper($matches[2])) {
        'G' => 1024 ** 3,
        'M' => 1024 ** 2,
        'K' => 1024,
        default => 1,
    };

    return $size > intdiv(PHP_INT_MAX, $multiplier) ? PHP_INT_MAX : $size * $multiplier;
}

/* ================================================================
   ΒΟΗΘΗΤΙΚΗ ΣΥΝΑΡΤΗΣΗ: Μετατροπή ημερομηνιών Excel → YYYY-MM-DD
================================================================ */
function convertDateExcelToDb($value)
{
    // Κενό → επιστροφή κενό
    if (trim($value) === "") return null;

    // Αν είναι ήδη YYYY-MM-DD
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return $value;
    }

    // Αν είναι DD/MM/YYYY
    if (preg_match('/^\d{2}([\/-])\d{2}\1\d{4}$/', $value)) {
        [$d, $m, $y] = preg_split('/[\/-]/', $value);
        return "$y-$m-$d";
    }

    // Numeric Excel date (π.χ. 45123)
    if (is_numeric($value)) {
        $unix = ((int)$value - 25569) * 86400;
        return date("Y-m-d", $unix);
    }

    return ""; // fallback
}

/* ================================================================
   ΟΤΑΝ ΓΙΝΕΤΑΙ UPLOAD ΑΡΧΕΙΟΥ EXCEL
================================================================ */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!isset($_FILES['excel_file'])) {
        http_response_code(400);
        $errors[] = 'Δεν ήταν δυνατή η ανάγνωση του αρχείου.';
    } elseif ($_FILES['excel_file']['error'] === UPLOAD_ERR_INI_SIZE || $_FILES['excel_file']['error'] === UPLOAD_ERR_FORM_SIZE) {
        http_response_code(413);
        $errors[] = 'Το αρχείο υπερβαίνει το επιτρεπόμενο μέγεθος.';
    } elseif ($_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        $errors[] = 'Δεν ήταν δυνατή η ανάγνωση του αρχείου.';
    } else {
        $file = (string)$_FILES['excel_file']['tmp_name'];
        $fileSize = (int)$_FILES['excel_file']['size'];
        $maxUploadBytes = importIniSizeBytes((string)ini_get('upload_max_filesize'));

        if (!is_uploaded_file($file) || !is_file($file) || $fileSize <= 0) {
            http_response_code(400);
            $errors[] = 'Δεν ήταν δυνατή η ανάγνωση του αρχείου.';
        } elseif ($fileSize > $maxUploadBytes) {
            http_response_code(413);
            $errors[] = 'Το αρχείο υπερβαίνει το επιτρεπόμενο μέγεθος.';
        } else {
            try {
                if (IOFactory::identify($file) !== 'Xlsx') {
                    http_response_code(400);
                    $errors[] = 'Το αρχείο πρέπει να είναι έγκυρο Excel XLSX.';
                } else {
                    $reader = IOFactory::createReader('Xlsx');
                    $reader->setReadEmptyCells(false);
                    $spreadsheet = $reader->load($file);
                    $sheet = $spreadsheet->getActiveSheet();
                    // Numbers can retain column dimensions through XFD; never expand the whole sheet.
                    $lastHeaderColumn = $sheet->getHighestDataColumn(1);
                    $headerRow = $sheet->rangeToArray("A1:{$lastHeaderColumn}1", null, true, true, true)[1];

                    $legacyHeaders = [
                        'A' => 'Κωδικός',
                        'B' => 'Ονοματεπώνυμο',
                        'C' => 'Ενεργός',
                        'D' => 'Ημερομηνία Έναρξης',
                        'E' => 'Ημερομηνία Διακοπής',
                        'F' => 'ΦΠΑ',
                        'G' => 'Τύπος ΦΠΑ',
                        'H' => 'Μισθοδοσία',
                    ];
                    $unifiedHeaders = [
                        'A' => 'Κωδικός',
                        'B' => 'Ονοματεπώνυμο',
                        'C' => 'ΑΦΜ',
                        'D' => 'Κατηγορία',
                        'E' => 'Τηλέφωνο',
                        'F' => 'Email',
                        'G' => 'Ενεργός',
                        'H' => 'Ημερομηνία Έναρξης',
                        'I' => 'Ημερομηνία Διακοπής',
                        'J' => 'ΦΠΑ',
                        'K' => 'Τύπος ΦΠΑ',
                        'L' => 'Μισθοδοσία',
                    ];
                    $clientHeaders = array_combine(range('A', 'K'), [
                        'Ονοματεπώνυμο', 'ΑΦΜ', 'Κατηγορία', 'Τηλέφωνο', 'Email', 'Ενεργός',
                        'Ημερομηνία Έναρξης', 'Ημερομηνία Διακοπής', 'ΦΠΑ', 'Τύπος ΦΠΑ', 'Μισθοδοσία',
                    ]);
                    $legacyLayout = trim((string)($headerRow['C'] ?? '')) === 'Ενεργός';
                    $withoutCode = trim((string)($headerRow['A'] ?? '')) === 'Ονοματεπώνυμο';
                    $requiredHeaders = $withoutCode ? $clientHeaders : ($legacyLayout ? $legacyHeaders : $unifiedHeaders);
                    $columns = array_flip($requiredHeaders);

                    foreach ($requiredHeaders as $col => $title) {
                        if (trim((string)($headerRow[$col] ?? '')) !== $title) {
                            $errors[] = "Η στήλη $col πρέπει να είναι: $title";
                        }
                    }

                    $partnerHeaders = array_keys(array_filter(
                        array_slice($headerRow, count($requiredHeaders), null, true),
                        static fn ($header): bool => trim((string)$header) === 'Συνεργάτης'
                    ));
                    if (count($partnerHeaders) > 1) {
                        $errors[] = 'Η στήλη Συνεργάτης πρέπει να εμφανίζεται μόνο μία φορά.';
                    }
                    $partnerColumn = $partnerHeaders[0] ?? null;
                    $readColumns = array_keys($requiredHeaders);
                    if ($partnerColumn !== null) {
                        $readColumns[] = $partnerColumn;
                    }

                    $partnerLookup = null;
                    $partnersByName = [];
                    $pendingRows = [];
                    $lastRow = max(array_map(
                        static fn (string $column): int => $sheet->getHighestDataRow($column),
                        $readColumns
                    ));
                    $lastColumn = array_key_last($requiredHeaders);
                    if (empty($errors) && $lastRow >= 2) {
                        foreach ($sheet->rangeToArrayYieldRows(
                            "A2:{$lastColumn}{$lastRow}", null, true, true, true
                        ) as $i => $cells) {
                            $partnerCell = $partnerColumn === null ? null : $partnerColumn . $i;
                            $partnerName = $partnerCell !== null && $sheet->cellExists($partnerCell)
                                ? trim($sheet->getCell($partnerCell)->getFormattedValue())
                                : '';
                            if ($partnerName === '' && !array_filter($cells, static fn ($cell): bool => trim((string)$cell) !== '')) {
                                continue;
                            }
                            $value = static function (string $header) use ($cells, $columns): string {
                                return isset($columns[$header]) ? trim((string)($cells[$columns[$header]] ?? '')) : '';
                            };
                            $fullname = $value('Ονοματεπώνυμο');
                            if ($fullname === '') {
                                $errors[] = "Γραμμή $i: λείπει υποχρεωτικό πεδίο.";
                                continue;
                            }

                            $category = crm_client_category_normalize($value('Κατηγορία') ?: 'Ατομική Επιχείρηση');
                            if (!crm_client_category_is_valid($category)) {
                                $errors[] = "Γραμμή $i: μη έγκυρη κατηγορία πελάτη.";
                                continue;
                            }
                            $partnerId = null;
                            if ($partnerName !== '') {
                                if (!isset($partnersByName[$partnerName])) {
                                    $partnerLookup ??= $mysqli->prepare('SELECT id FROM partners WHERE fullname = ? LIMIT 2');
                                    $partnerLookup->execute([$partnerName]);
                                    $partnersByName[$partnerName] = $partnerLookup->get_result()->fetch_all(MYSQLI_ASSOC);
                                }
                                $matches = $partnersByName[$partnerName];
                                if (count($matches) !== 1) {
                                    $reason = $matches ? 'περισσότεροι από ένας συνεργάτες' : 'δεν βρέθηκε συνεργάτης';
                                    $errors[] = "Γραμμή $i: $reason για το όνομα «$partnerName».";
                                    continue;
                                }
                                $partnerId = (int)$matches[0]['id'];
                            }
                            $pendingRows[] = [
                                'partner_id' => $partnerId,
                                'fullname' => $fullname,
                                'afm' => $value('ΑΦΜ'),
                                'category' => $category,
                                'phone' => $value('Τηλέφωνο'),
                                'email' => $value('Email'),
                                'is_active' => $value('Ενεργός') === 'ΝΑΙ' ? 1 : 0,
                                'start_date' => convertDateExcelToDb($value('Ημερομηνία Έναρξης')),
                                'end_date' => convertDateExcelToDb($value('Ημερομηνία Διακοπής')),
                                'has_vat' => $value('ΦΠΑ') === 'ΝΑΙ' ? 1 : 0,
                                'vat_type' => $value('Τύπος ΦΠΑ') ?: null,
                                'has_payroll' => $value('Μισθοδοσία') === 'ΝΑΙ' ? 1 : 0,
                            ];
                        }
                    }

                    if (empty($errors) && $pendingRows) {
                        $mysqli->begin_transaction();
                        try {
                            $stmt = $mysqli->prepare(
                                'INSERT INTO clients ' .
                                '(name, afm, category, phone, email, has_professional_profile, ' .
                                'professional_is_active, professional_start_date, professional_end_date, ' .
                                'professional_has_vat, professional_vat_type, professional_has_payroll, partner_id) ' .
                                'VALUES (?,?,?,?,?,1,?,?,?,?,?,?,?)'
                            );
                            foreach ($pendingRows as $row) {
                                $stmt->bind_param(
                                    'sssssissisii',
                                    $row['fullname'], $row['afm'], $row['category'], $row['phone'], $row['email'],
                                    $row['is_active'], $row['start_date'], $row['end_date'],
                                    $row['has_vat'], $row['vat_type'], $row['has_payroll'], $row['partner_id']
                                );
                                $stmt->execute();
                            }
                            $mysqli->commit();
                            $inserted = count($pendingRows);
                        } catch (Throwable $e) {
                            $mysqli->rollback();
                            throw $e;
                        }
                    }
                }
            } catch (Throwable $e) {
                // Keep file paths and parser/database details out of the response.
                if (empty($errors)) {
                    http_response_code(400);
                    $errors[] = 'Δεν ήταν δυνατή η ανάγνωση του αρχείου.';
                }
            }
        }
    }

    if ($errors && http_response_code() === 200) {
        http_response_code(400);
    }
    if ($inserted > 0) {
        $message = "Επιτυχής εισαγωγή: $inserted εγγραφές.";
    }
}

if ($inserted > 0 && empty($errors)) {
    header("Refresh: 2; URL=../active_professionals.php");
}

require dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-container">

    <h2>Εισαγωγή Επαγγελματιών και Πελατών</h2>
    <p>Το αρχείο Excel περιλαμβάνει 11 στήλες, από Ονοματεπώνυμο έως Μισθοδοσία, χωρίς Κωδικό. Υποστηρίζονται επίσης τα παλιά αρχεία 12 και 8 στηλών· ο Κωδικός τους αγνοείται. Η εισαγωγή προσθέτει νέες εγγραφές.</p>
    <p>Προαιρετικά, προσθέστε στήλη «Συνεργάτης» μετά τη Μισθοδοσία. Συμπληρώστε το όνομα όπως εμφανίζεται στους Συνεργάτες ή αφήστε το κελί κενό.</p>

    <?php if ($message): ?>
        <div class="card card-green" style="margin-bottom:15px;">
            <?= htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="card card-yellow" style="margin-bottom:15px;">
            <b>Παρουσιάστηκαν σφάλματα:</b><br>
            <?php foreach ($errors as $err): ?>
                • <?= htmlspecialchars($err, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?><br>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="form-card">
        <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>

            <div class="form-row">
                <div class="form-group">
                    <label>Επιλογή αρχείου Excel</label>
                    <input type="file" name="excel_file" accept=".xlsx" required>
                </div>
            </div>

            <div class="form-actions">
                <a href="../active_professionals.php" class="btn btn-secondary">Άκυρο</a>

                <button class="btn btn-primary">Εισαγωγή</button>
            </div>

        </form>
    </div>

</div>

<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
