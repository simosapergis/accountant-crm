<?php
declare(strict_types=1);

return static function (mysqli $db): void {
    // Preserve the checksum of the earlier migration already applied locally.
    // The Greek case-insensitive column collation matches the old label to this spelling.
    $db->query("ALTER TABLE clients MODIFY category ENUM('Ιδιώτης','Ατομική Επιχείρηση','Εταιρεία') DEFAULT 'Ιδιώτης'");
};
