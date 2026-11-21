<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class ClientCategoryMigrationTest extends TestCase
{
    private mysqli $db;

    protected function setUp(): void
    {
        self::assertTrue(CRM_TEST_DB_SAFE);
        self::assertSame(CRM_TEST_DATABASE, getenv('DB_NAME'));
        $this->db = new mysqli((string)getenv('DB_HOST'), (string)getenv('DB_USER'), (string)getenv('DB_PASSWORD'), CRM_TEST_DATABASE);
        self::assertSame(CRM_TEST_DATABASE, $this->db->query('SELECT DATABASE()')->fetch_row()[0]);
        $this->db->set_charset('utf8mb4');
        // This connection-owned table shadows clients without changing application records.
        $this->db->query("CREATE TEMPORARY TABLE clients (id INT PRIMARY KEY, name VARCHAR(100), category ENUM('Ιδιώτης','Επιχείρηση','Λοιπά') DEFAULT 'Ιδιώτης') CHARACTER SET utf8mb4");
    }

    protected function tearDown(): void
    {
        if (isset($this->db)) {
            $this->db->close();
        }
    }

    private function migration(): callable
    {
        $file = CRM_TEST_APP_ROOT . '/migrations/20261120_001_client_categories.php';
        self::assertFileExists($file);
        return require $file;
    }

    public function testLegacyCategoriesAreMappedWithoutLosingClientIdentitiesAndRerunIsSafe(): void
    {
        $this->db->query("INSERT INTO clients VALUES (1,'Private','Ιδιώτης'),(2,'Business','Επιχείρηση'),(3,'Other','Λοιπά'),(4,'Unspecified',NULL)");
        $migrate = $this->migration();
        $migrate($this->db);
        $expected = [
            ['id'=>'1','name'=>'Private','category'=>'Ιδιώτης'],
            ['id'=>'2','name'=>'Business','category'=>'Ατομική επιχείρηση'],
            ['id'=>'3','name'=>'Other','category'=>'Ιδιώτης'],
            ['id'=>'4','name'=>'Unspecified','category'=>null],
        ];
        self::assertSame($expected, $this->db->query('SELECT * FROM clients ORDER BY id')->fetch_all(MYSQLI_ASSOC));
        $columns = $this->db->query("SHOW COLUMNS FROM clients LIKE 'category'")->fetch_assoc();
        self::assertSame("enum('Ιδιώτης','Ατομική επιχείρηση','Εταιρεία')", $columns['Type']);
        self::assertSame('Ιδιώτης', $columns['Default']);
        $this->db->query("INSERT INTO clients VALUES (5,'Company','Εταιρεία')");
        $migrate($this->db);
        self::assertSame('Εταιρεία', $this->db->query('SELECT category FROM clients WHERE id=5')->fetch_row()[0]);
        self::assertSame($expected, $this->db->query('SELECT * FROM clients WHERE id<5 ORDER BY id')->fetch_all(MYSQLI_ASSOC));
        $capitalize = require CRM_TEST_APP_ROOT . '/migrations/20261120_002_client_category_capitalization.php';
        $capitalize($this->db);
        self::assertSame('Ατομική Επιχείρηση', $this->db->query('SELECT category FROM clients WHERE id=2')->fetch_row()[0]);
        self::assertSame('Εταιρεία', $this->db->query('SELECT category FROM clients WHERE id=5')->fetch_row()[0]);
        self::assertSame("enum('Ιδιώτης','Ατομική Επιχείρηση','Εταιρεία')", $this->db->query("SHOW COLUMNS FROM clients LIKE 'category'")->fetch_assoc()['Type']);
        $capitalize($this->db);
        self::assertSame('Ατομική Επιχείρηση', $this->db->query('SELECT category FROM clients WHERE id=2')->fetch_row()[0]);
    }

    public function testUnexpectedExistingCategoryStopsBeforeChangingTheSchemaOrData(): void
    {
        $this->db->query("ALTER TABLE clients MODIFY category VARCHAR(100) DEFAULT 'Ιδιώτης'");
        $this->db->query("INSERT INTO clients VALUES (1,'Business','Επιχείρηση'),(2,'Unknown','Unexpected')");
        $migrate = $this->migration();
        try {
            $migrate($this->db);
            self::fail('Unexpected categories must stop the migration before DDL or remapping.');
        } catch (RuntimeException $error) {
            self::assertNotSame('', $error->getMessage());
        }
        self::assertSame(['Επιχείρηση', 'Unexpected'], array_column($this->db->query('SELECT category FROM clients ORDER BY id')->fetch_all(MYSQLI_ASSOC), 'category'));
        self::assertSame('varchar(100)', $this->db->query("SHOW COLUMNS FROM clients LIKE 'category'")->fetch_assoc()['Type']);
    }
}
