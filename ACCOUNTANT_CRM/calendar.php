<?php
require_once __DIR__ . '/includes/auth.php';

$pageTitle = "Ημερολόγιο";
require __DIR__ . '/includes/header.php';
?>

<div class="page-container">
    <iframe
        class="google-calendar-embed"
        title="Ημερολόγιο Google"
        src="https://calendar.google.com/calendar/embed?src=8c839132d17f0390b134eb42a706a00da5942ff5c4cb02c4639ee7a0a60ea25b%40group.calendar.google.com&amp;hl=el&amp;ctz=Europe%2FAthens"
        style="display: block; width: 100%; border: 0;"
        height="600"
    ></iframe>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
