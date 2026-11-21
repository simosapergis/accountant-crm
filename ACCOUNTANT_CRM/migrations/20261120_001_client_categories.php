<?php
declare(strict_types=1);

return static function (mysqli $db): void {
    $invalid = $db->query("SELECT COUNT(*) FROM clients WHERE category IS NOT NULL AND category NOT IN ('Ιδιώτης','Επιχείρηση','Λοιπά','Ατομική επιχείρηση','Εταιρεία')")->fetch_row()[0];
    if ((int)$invalid > 0) {
        throw new RuntimeException('Unexpected client categories; review existing data before migrating.');
    }
    // Expand before mapping so strict SQL mode never truncates a category.
    $db->query("ALTER TABLE clients MODIFY category ENUM('Ιδιώτης','Επιχείρηση','Λοιπά','Ατομική επιχείρηση','Εταιρεία') DEFAULT 'Ιδιώτης'");
    $db->query("UPDATE clients SET category = CASE category WHEN 'Επιχείρηση' THEN 'Ατομική επιχείρηση' WHEN 'Λοιπά' THEN 'Ιδιώτης' ELSE category END WHERE category IN ('Επιχείρηση','Λοιπά')");
    $db->query("ALTER TABLE clients MODIFY category ENUM('Ιδιώτης','Ατομική επιχείρηση','Εταιρεία') DEFAULT 'Ιδιώτης'");
};
