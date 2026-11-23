<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require_once CRM_TEST_APP_ROOT . '/vendor/autoload.php';

final class ClientImportWithoutCodeTest extends TestCase
{
    private const HEADERS = ['Ονοματεπώνυμο','ΑΦΜ','Κατηγορία','Τηλέφωνο','Email','Ενεργός','Ημερομηνία Έναρξης','Ημερομηνία Διακοπής','ΦΠΑ','Τύπος ΦΠΑ','Μισθοδοσία'];
    private const LEGACY_HEADERS = ['Κωδικός','Ονοματεπώνυμο','Ενεργός','Ημερομηνία Έναρξης','Ημερομηνία Διακοπής','ΦΠΑ','Τύπος ΦΠΑ','Μισθοδοσία'];
    private mysqli $db;
    private string $prefix;
    private string $cookie;

    protected function setUp(): void
    {
        self::assertTrue(CRM_TEST_DB_SAFE);
        self::assertSame(CRM_TEST_DATABASE, getenv('DB_NAME'));
        $this->db = new mysqli((string)getenv('DB_HOST'), (string)getenv('DB_USER'), (string)getenv('DB_PASSWORD'), CRM_TEST_DATABASE);
        self::assertSame(CRM_TEST_DATABASE, $this->db->query('SELECT DATABASE()')->fetch_row()[0]);
        $this->db->set_charset('utf8mb4');
        $this->prefix = 'IMPORT-NOCODE-' . bin2hex(random_bytes(6));
        $login = $this->request('/login.php');
        $cookie = $this->sessionCookie($login['headers']);
        $login = $this->request('/login.php', $cookie, http_build_query(['username'=>'w01-fake-user','password'=>'W01-Fictional-Password-2026','_csrf_token'=>$this->token($login['body'])]), 'application/x-www-form-urlencoded');
        self::assertSame(302, $login['status']);
        $this->cookie = $this->sessionCookie($login['headers']);
    }

    protected function tearDown(): void
    {
        if (isset($this->db)) {
            if (isset($this->prefix)) {
                $stmt = $this->db->prepare('DELETE FROM clients WHERE name LIKE ?');
                $stmt->execute([$this->prefix . '%']);
                $stmt = $this->db->prepare('DELETE FROM partners WHERE fullname LIKE ?');
                $stmt->execute([$this->prefix . '%']);
            }
            $this->db->close();
        }
    }

    public function testElevenColumnWorkbookImportsEveryClientFieldWithoutACode(): void
    {
        $response = $this->upload([self::HEADERS, $this->row(' Πλήρης')]);
        self::assertSame(200, $response['status'], 'The app rejected a supported XLSX layout.');
        self::assertStringContainsString('Επιτυχής εισαγωγή: 1 εγγραφές.', $response['body']);
        $stmt = $this->db->prepare('SELECT name,afm,category,phone,email,has_professional_profile,professional_code,professional_is_active,professional_start_date,professional_end_date,professional_has_vat,professional_vat_type,professional_has_payroll FROM clients WHERE name=?');
        $stmt->execute([$this->prefix . ' Πλήρης']);
        self::assertSame([
            'name'=>$this->prefix . ' Πλήρης','afm'=>'012345678','category'=>'Ατομική Επιχείρηση','phone'=>'2100000123','email'=>'fictional@example.com',
            'has_professional_profile'=>1,'professional_code'=>null,'professional_is_active'=>0,'professional_start_date'=>'1986-03-12','professional_end_date'=>'2026-11-20',
            'professional_has_vat'=>1,'professional_vat_type'=>'Μηνιαίο','professional_has_payroll'=>1,
        ], $stmt->get_result()->fetch_assoc());
    }

    public function testOldTwelveColumnWorkbooksIgnoreBlankAndRepeatedCodes(): void
    {
        $headers = array_merge(['Κωδικός'], self::HEADERS);
        $response = $this->upload([$headers, array_merge([''], $this->row(' Blank')), array_merge(['REPEATED'], $this->row(' Repeat A')), array_merge(['REPEATED'], $this->row(' Repeat B'))]);
        self::assertSame(200, $response['status'], 'The app rejected a supported XLSX layout.');
        self::assertStringContainsString('Επιτυχής εισαγωγή: 3 εγγραφές.', $response['body']);
        $rows = $this->importedRows();
        self::assertCount(3, $rows);
        foreach ($rows as $row) self::assertNull($row['professional_code']);
    }

    public function testOldEightColumnWorkbookIgnoresTheCodeAndKeepsLegacyDateInput(): void
    {
        $response = $this->upload([self::LEGACY_HEADERS, ['', $this->prefix . ' Legacy', 'ΝΑΙ', '12/03/1986', '', 'ΝΑΙ', 'Τριμηνιαίο', 'ΟΧΙ']]);
        self::assertSame(200, $response['status'], 'The app rejected a supported XLSX layout.');
        $stmt = $this->db->prepare('SELECT professional_code,category,professional_start_date,professional_end_date FROM clients WHERE name=?');
        $stmt->execute([$this->prefix . ' Legacy']);
        self::assertSame(['professional_code'=>null,'category'=>'Ατομική Επιχείρηση','professional_start_date'=>'1986-03-12','professional_end_date'=>null], $stmt->get_result()->fetch_assoc());
    }

    public function testPartnerColumnAssignsAnExistingPartnerAndAllowsBlankValues(): void
    {
        $partner = $this->prefix . ' Συνεργάτης';
        $partnerId = $this->createPartner($partner);
        foreach ([[], ['Κωδικός']] as $prefixColumns) {
            $prefixValues = $prefixColumns === [] ? [] : ['IGNORED'];
            $response = $this->upload([
                [...$prefixColumns, ...self::HEADERS, 'Συνεργάτης'],
                [...$prefixValues, ...$this->row(' Assigned ' . count($prefixColumns)), ' ' . $partner . ' '],
                [...$prefixValues, ...$this->row(' Blank ' . count($prefixColumns)), ''],
            ]);
            self::assertSame(200, $response['status']);
        }
        self::assertSame(200, $this->upload([self::HEADERS, $this->row(' Omitted')])['status']);

        $stmt = $this->db->prepare('SELECT name, partner_id FROM clients WHERE name LIKE ? ORDER BY id');
        $stmt->execute([$this->prefix . '%']);
        self::assertSame([
            [$this->prefix . ' Assigned 0', $partnerId],
            [$this->prefix . ' Blank 0', null],
            [$this->prefix . ' Assigned 1', $partnerId],
            [$this->prefix . ' Blank 1', null],
            [$this->prefix . ' Omitted', null],
        ], $stmt->get_result()->fetch_all());
    }

    public function testUnknownOrAmbiguousPartnerRejectsTheWorkbookWithoutImportingOtherRows(): void
    {
        $ambiguous = $this->prefix . ' Ίδιο όνομα';
        $this->createPartner($ambiguous);
        $this->createPartner($ambiguous);

        foreach ([$this->prefix . ' Άγνωστος', $ambiguous] as $invalidPartner) {
            $response = $this->upload([
                [...self::HEADERS, 'Συνεργάτης'],
                [...$this->row(' Valid'), ''],
                [...$this->row(' Invalid'), $invalidPartner],
            ]);
            self::assertSame(400, $response['status'], 'An invalid partner name must reject the workbook.');
            self::assertStringContainsString('Γραμμή 3', $response['body']);
            self::assertCount(0, $this->importedRows());
        }
    }

    private function createPartner(string $name): int
    {
        $stmt = $this->db->prepare('INSERT INTO partners (fullname) VALUES (?)');
        $stmt->execute([$name]);
        return $this->db->insert_id;
    }

    public function testMalformedHeadersDoNotPartiallyImportRows(): void
    {
        $headers = self::HEADERS;
        $headers[4] = 'Wrong Email Header';
        $response = $this->upload([$headers, $this->row(' Header')]);
        self::assertSame(400, $response['status']);
        self::assertCount(0, $this->importedRows());
    }

    public function testWideFormattedWorkbookImports184ClientsWithoutExpandingEmptyColumns(): void
    {
        $rows = [self::HEADERS];
        for ($i = 1; $i <= 184; $i++) {
            $rows[] = $this->row(' Wide ' . $i);
        }
        $response = $this->upload($rows, static function (Spreadsheet $book): void {
            // Numbers exports can retain a column dimension through Excel's last column.
            $sheet = $book->getActiveSheet();
            for ($column = 16; $column <= 16384; $column++) {
                $sheet->getColumnDimensionByColumn($column)->setWidth(8.85);
            }
            $sheet->getStyle('A1:XFD1')->getFont()->setBold(true);
        });
        self::assertSame(200, $response['status'], 'A wide formatted workbook exhausted the import request or was rejected.');
        self::assertStringContainsString('Επιτυχής εισαγωγή: 184 εγγραφές.', $response['body']);
        self::assertCount(184, $this->importedRows());
    }

    public function testBlankFormattedTrailingRowsAreIgnored(): void
    {
        $response = $this->upload([self::HEADERS, $this->row(' Trailing blanks')], static function (Spreadsheet $book): void {
            $book->getActiveSheet()->getStyle('A3:K8')->getFont()->setBold(true);
        });
        self::assertSame(200, $response['status']);
        self::assertStringContainsString('Επιτυχής εισαγωγή: 1 εγγραφές.', $response['body']);
        self::assertCount(1, $this->importedRows());
    }

    public function testMissingNameRejectsTheEntireWorkbook(): void
    {
        $invalid = $this->row(' Invalid');
        $invalid[0] = '';
        $response = $this->upload([self::HEADERS, $this->row(' Valid'), $invalid]);
        self::assertSame(400, $response['status']);
        self::assertCount(0, $this->importedRows());
    }

    public function testRenamedCsvAndCorruptArchivesAreRejectedWithoutWritingClients(): void
    {
        foreach (["Ονοματεπώνυμο,ΑΦΜ\nFictional,012345678\n", "PK\x03\x04invalid archive"] as $contents) {
            $response = $this->uploadContents($contents);
            self::assertSame(400, $response['status']);
            self::assertStringNotContainsString('Fatal error', $response['body']);
            self::assertStringNotContainsString('Stack trace', $response['body']);
            self::assertCount(0, $this->importedRows());
        }
    }

    private function row(string $suffix): array
    {
        return [$this->prefix . $suffix,'012345678','Ατομική Επιχείρηση','2100000123','fictional@example.com','ΟΧΙ','12-03-1986','20-11-2026','ΝΑΙ','Μηνιαίο','ΝΑΙ'];
    }

    private function importedRows(): array
    {
        $stmt = $this->db->prepare('SELECT id,professional_code FROM clients WHERE name LIKE ? ORDER BY id');
        $stmt->execute([$this->prefix . '%']);
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    private function upload(array $rows, ?callable $configure = null): array
    {
        $book = new Spreadsheet();
        foreach ($rows as $r => $row) foreach ($row as $c => $value) {
            $book->getActiveSheet()->getCell([$c + 1, $r + 1])->setValueExplicit((string)$value, DataType::TYPE_STRING);
        }
        if ($configure !== null) {
            $configure($book);
        }
        $path = tempnam(sys_get_temp_dir(), 'crm-import-nocode-');
        try {
            (new Xlsx($book))->save($path);
            return $this->uploadContents((string)file_get_contents($path));
        } finally {
            unlink($path);
            $book->disconnectWorksheets();
        }
    }

    private function uploadContents(string $contents): array
    {
        $form = $this->request('/imports/import_active_professionals.php', $this->cookie);
        $boundary = 'NoCodeBoundary' . bin2hex(random_bytes(10));
        $body = '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"_csrf_token\"\r\n\r\n" . $this->token($form['body']) . "\r\n";
        $body .= '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"excel_file\"; filename=\"fictional.xlsx\"\r\nContent-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet\r\n\r\n" . $contents . "\r\n--" . $boundary . "--\r\n";
        return $this->request('/imports/import_active_professionals.php', $this->cookie, $body, 'multipart/form-data; boundary=' . $boundary);
    }

    private function token(string $body): string
    {
        preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $body, $matches);
        self::assertNotEmpty($matches[1] ?? '');
        return $matches[1];
    }

    private function sessionCookie(array $headers): string
    {
        foreach ($headers as $header) if (stripos($header, 'Set-Cookie: PHPSESSID=') === 0) return explode(';', substr($header, 12))[0];
        self::fail('Session cookie missing.');
    }

    private function request(string $path, string $cookie = '', ?string $body = null, string $type = ''): array
    {
        $context = stream_context_create(['http'=>['method'=>$body===null?'GET':'POST','header'=>'Cookie: ' . $cookie . "\r\nContent-Type: " . $type,'content'=>$body ?? '', 'ignore_errors'=>true,'follow_location'=>0]]);
        $response = file_get_contents(rtrim((string)getenv('CRM_BASE_URL'), '/') . $path, false, $context);
        $headers = $http_response_header ?? [];
        preg_match('/\s(\d{3})\s/', $headers[0] ?? '', $status);
        return ['status'=>(int)($status[1] ?? 0),'body'=>(string)$response,'headers'=>$headers];
    }
}
