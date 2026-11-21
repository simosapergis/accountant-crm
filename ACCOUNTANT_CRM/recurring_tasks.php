<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Επαναλαμβανόμενες εργασίες';
$result = $mysqli->query(
    'SELECT r.*, c.name AS client_name, p.fullname AS partner_name, ' .
    '(SELECT COUNT(*) FROM recurrence_occurrences o WHERE o.rule_id=r.id) AS occurrence_count ' .
    'FROM recurring_task_rules r JOIN clients c ON c.id=r.client_id LEFT JOIN partners p ON p.id=r.partner_id ' .
    'ORDER BY (r.state=\'active\') DESC, r.id DESC'
);
require __DIR__ . '/includes/header.php';
?>
<div class="page-container">
    <h2>Επαναλαμβανόμενες εργασίες</h2>
    <?php if ($result->num_rows === 0): ?>
        <section class="empty-state" aria-labelledby="recurring-empty-title">
            <h3 id="recurring-empty-title">Δεν υπάρχουν ακόμη επαναλαμβανόμενες εργασίες</h3>
            <p>Για να δημιουργήσετε την πρώτη, προσθέστε εργασία και ενεργοποιήστε τη μηνιαία επανάληψη στη φόρμα.</p>
            <a href="task_form.php" class="btn btn-primary">Δημιουργία εργασίας</a>
        </section>
    <?php else: ?>
    <section class="recurring-mobile-list" aria-label="Επαναλαμβανόμενες εργασίες">
        <?php while ($rule = $result->fetch_assoc()): ?>
            <?php $isActive = $rule['state'] === 'active'; ?>
            <article class="recurring-mobile-card">
                <div class="recurring-mobile-card-top">
                    <div class="recurring-mobile-name-group">
                        <span class="recurring-mobile-field-label">Πελάτης</span>
                        <p class="recurring-mobile-client"><?= htmlspecialchars((string)$rule['client_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
                    </div>
                    <span class="recurring-status-pill <?= $isActive ? 'recurring-status-active' : 'recurring-status-stopped' ?>"><?= $isActive ? 'Ενεργός' : 'Σταματημένη' ?></span>
                </div>
                <h3 class="recurring-mobile-title"><?= htmlspecialchars((string)$rule['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h3>
                <dl class="recurring-mobile-details">
                    <div><dt>Ημέρα</dt><dd><?= (int)$rule['day_of_month'] ?> του μήνα</dd></div>
                    <div><dt>Έναρξη</dt><dd><?= htmlspecialchars(substr(greekDateFromDb($rule['start_month']), 3), ENT_QUOTES, 'UTF-8') ?></dd></div>
                    <div><dt>Αμοιβή</dt><dd><?= formatMoney($rule['fee']) ?></dd></div>
                    <div><dt>Εργασίες</dt><dd><?= (int)$rule['occurrence_count'] ?></dd></div>
                </dl>
                <a class="btn btn-secondary" href="recurring_task_form.php?<?= $isActive ? 'id' : 'restart_id' ?>=<?= (int)$rule['id'] ?>"><?= $isActive ? 'Ρυθμίσεις' : 'Επανέναρξη' ?></a>
            </article>
        <?php endwhile; ?>
    </section>
    <?php $result->data_seek(0); ?>
    <div class="table-wrapper recurring-table-wrapper"><table class="recurring-table">
        <thead><tr><th>Πελάτης</th><th>Τίτλος</th><th>Ημέρα</th><th>Έναρξη</th><th>Αμοιβή</th><th>Κατάσταση</th><th>Εργασίες</th><th>Ρυθμίσεις</th></tr></thead>
        <tbody>
        <?php while ($rule = $result->fetch_assoc()): ?>
            <tr>
                <td><?= htmlspecialchars((string)$rule['client_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                <td><?= htmlspecialchars((string)$rule['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                <td><?= (int)$rule['day_of_month'] ?></td>
                <td><?= htmlspecialchars(substr(greekDateFromDb($rule['start_month']), 3), ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= formatMoney($rule['fee']) ?></td>
                <td><?= $rule['state'] === 'active' ? 'Ενεργός' : 'Σταματημένη' ?></td>
                <td><?= (int)$rule['occurrence_count'] ?></td>
                <td><a class="btn btn-secondary" href="recurring_task_form.php?<?= $rule['state'] === 'active' ? 'id' : 'restart_id' ?>=<?= (int)$rule['id'] ?>"><?= $rule['state'] === 'active' ? 'Ρυθμίσεις' : 'Επανέναρξη' ?></a></td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
