<?php
declare(strict_types=1);

return static function (mysqli $db): void {
    $constraint = $db->query("SELECT 1 FROM information_schema.REFERENTIAL_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE()
          AND TABLE_NAME = 'clients'
          AND CONSTRAINT_NAME = 'fk_clients_partner'");
    if ($constraint->num_rows === 0) {
        $db->query('ALTER TABLE clients
            ADD COLUMN IF NOT EXISTS partner_id INT DEFAULT NULL,
            ADD CONSTRAINT fk_clients_partner
                FOREIGN KEY (partner_id) REFERENCES partners (id) ON DELETE SET NULL');
    }
};
