<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class W02ExportSqlTest extends TestCase
{
    public function testTaskExportRejectsArraySearchFiltersWithoutServerError(): void
    {
        $response = $this->request('/exports/export_tasks_excel.php?search%5B%5D=fixture');

        self::assertSame(400, $response['status'], $response['body']);
    }

    public function testClientPdfExportRejectsArrayCategoryFilterWithoutServerError(): void
    {
        $response = $this->request('/exports/export_clients_pdf.php?category%5B%5D=fixture');

        self::assertSame(400, $response['status'], $response['body']);
    }

    public function testPartnerAnalysisExcelRejectsSqlLikePartnerIdentifier(): void
    {
        $response = $this->request('/exports/export_analysis_partners_excel.php?' . http_build_query([
            'partner_id' => '910001 OR 1=1',
        ]));

        self::assertSame(400, $response['status']);
        self::assertStringNotContainsString('W01 Fixture Task', $response['body']);
    }

    public function testPartnerAnalysisPdfRejectsSqlLikePartnerIdentifier(): void
    {
        $response = $this->request('/exports/export_analysis_partners_pdf.php?' . http_build_query([
            'partner_id' => '910001 OR 1=1',
        ]));

        self::assertSame(400, $response['status']);
        self::assertStringNotContainsString('W01 Fixture Task', $response['body']);
    }

    public function testPartnerAnalysisExportsUseTheSelectedNumericPartnerId(): void
    {
        $excel = $this->request('/exports/export_analysis_partners_excel.php?partner_id=910001');
        $pdf = $this->request('/exports/export_analysis_partners_pdf.php?partner_id=910001');

        self::assertSame(200, $excel['status']);
        self::assertStringStartsWith('PK', $excel['body']);
        self::assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $excel['headers']['content-type']
        );
        self::assertSame(200, $pdf['status']);
        self::assertStringStartsWith('%PDF-', $pdf['body']);
        self::assertStringContainsString('attachment;', strtolower($pdf['headers']['content-disposition']));

        $pdfPath = tempnam(sys_get_temp_dir(), 'crm-analysis-partner-');
        self::assertNotFalse($pdfPath);
        try {
            file_put_contents($pdfPath, $pdf['body']);
            exec('pdftotext -layout ' . escapeshellarg($pdfPath) . ' -', $pdfText, $status);
            self::assertSame(0, $status);
            self::assertStringContainsString('Ανάλυση Συνεργάτη', implode("\n", $pdfText));
            self::assertStringContainsString('W01 Fixture Task', implode("\n", $pdfText));
            self::assertStringNotContainsString('????', implode("\n", $pdfText));
        } finally {
            unlink($pdfPath);
        }
    }

    public function testTaskExportsTreatSqlLikeSearchAsFilterData(): void
    {
        $query = http_build_query(['search' => "' OR 1=1 --"]);
        $excel = $this->request('/exports/export_tasks_excel.php?' . $query);
        $pdf = $this->request('/exports/export_tasks_pdf.php?' . $query);

        self::assertSame(200, $excel['status']);
        self::assertStringStartsWith('PK', $excel['body']);
        self::assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $excel['headers']['content-type']
        );
        self::assertSame(200, $pdf['status']);
        self::assertStringStartsWith('%PDF-', $pdf['body']);
        self::assertStringContainsString('attachment;', strtolower($pdf['headers']['content-disposition']));
        $pdfText = self::extractPdfText($pdf['body']);
        self::assertStringContainsString('Αναφορά Εργασιών', $pdfText);
        self::assertStringNotContainsString('????', $pdfText);
    }

    public function testClientExportsTreatSqlLikeCategoryAsFilterData(): void
    {
        $query = http_build_query(['category' => "Ιδιώτης' OR 1=1 --"]);
        $excel = $this->request('/exports/export_clients_excel.php?' . $query);
        $pdf = $this->request('/exports/export_clients_pdf.php?' . $query);

        self::assertSame(200, $excel['status']);
        self::assertNotContains('W01 Fixture Client', array_column(self::xlsxRows($excel['body']), 0));
        self::assertSame(200, $pdf['status']);
        self::assertStringNotContainsString('W01 Fixture Client', self::extractPdfText($pdf['body']));
    }

    public function testClientExportsHonorListBalanceFilterValues(): void
    {
        $positiveExcel = $this->request('/exports/export_clients_excel.php?balance=positive');
        $zeroExcel = $this->request('/exports/export_clients_excel.php?balance=zero');
        $positivePdf = $this->request('/exports/export_clients_pdf.php?balance=positive');
        $zeroPdf = $this->request('/exports/export_clients_pdf.php?balance=zero');

        self::assertSame(200, $positiveExcel['status']);
        self::assertSame(200, $zeroExcel['status']);
        self::assertContains('W01 Fixture Client', array_column(self::xlsxRows($positiveExcel['body']), 0));
        self::assertNotContains('W01 Fixture Client', array_column(self::xlsxRows($zeroExcel['body']), 0));
        self::assertSame(200, $positivePdf['status']);
        self::assertSame(200, $zeroPdf['status']);
        self::assertStringContainsString('W01 Fixture Client', self::extractPdfText($positivePdf['body']));
        self::assertStringNotContainsString('W01 Fixture Client', self::extractPdfText($zeroPdf['body']));
    }

    public function testClientExcelExportPreservesSelectedDateSort(): void
    {
        $base = '/exports/export_clients_excel.php?search=W01+Summary&entity=professional&sort=start_date';
        $earlier = 'W01 Summary Inactive Company';
        $later = 'W01 Summary Active Sole Proprietor';

        foreach (['asc' => [$earlier, $later], 'desc' => [$later, $earlier]] as $direction => $expected) {
            $response = $this->request($base . '&dir=' . $direction);
            self::assertSame(200, $response['status']);
            $rows = self::xlsxRows($response['body']);
            self::assertSame($expected, array_column(array_slice($rows, 1), 0));
        }
    }

    public function testProfessionalExportsTreatSqlLikeVatTypeAsFilterData(): void
    {
        $query = http_build_query(['vat_type' => "Μηνιαίο' OR 1=1 --"]);
        $excel = $this->request('/exports/export_active_professionals_excel.php?' . $query);

        self::assertSame(200, $excel['status']);
        self::assertXlsxDoesNotContain($excel['body'], 'W02-XSS-');
    }

    public function testProfessionalExcelExportUsesTheListPageFilterNames(): void
    {
        $response = $this->request('/exports/export_active_professionals_excel.php?is_active=0&has_vat=1');

        self::assertSame(200, $response['status']);
        self::assertXlsxDoesNotContain($response['body'], 'W02-XSS-');
    }

    public function testProfessionalExportLinksEscapeQueryStringInHtmlAttribute(): void
    {
        $response = $this->request('/active_professionals.php?search=fictional&is_active=1');

        self::assertSame(200, $response['status']);
        self::assertStringContainsString('search=fictional&amp;is_active=1', $response['body']);
    }

    public function testAuthenticatedPagesAndExportsDisableSharedCaching(): void
    {
        $page = $this->request('/tasks.php');
        $export = $this->request('/exports/export_tasks_excel.php');
        $xlsxExport = $this->request('/exports/export_active_professionals_excel.php');

        self::assertStringContainsString('no-store', strtolower($page['headers']['cache-control'] ?? ''));
        self::assertStringContainsString('private', strtolower($page['headers']['cache-control'] ?? ''));
        self::assertSame('no-cache', strtolower($page['headers']['pragma'] ?? ''));
        self::assertStringContainsString('no-store', strtolower($export['headers']['cache-control'] ?? ''));
        self::assertStringContainsString('no-store', strtolower($xlsxExport['headers']['cache-control'] ?? ''));
    }

    public function testSpreadsheetExportsKeepUntrustedTextAsLiteralText(): void
    {
        $db = new mysqli(
            (string)getenv('DB_HOST'),
            (string)getenv('DB_USER'),
            (string)getenv('DB_PASSWORD'),
            (string)getenv('DB_NAME')
        );
        self::assertSame(CRM_TEST_DATABASE, $db->query('SELECT DATABASE()')->fetch_row()[0]);

        $professionalBefore = $db->query('SELECT fullname FROM active_professionals WHERE id = 910099')->fetch_assoc();
        if ($professionalBefore === null) {
            $stmt = $db->prepare(
                "INSERT INTO active_professionals " .
                "(id, code, fullname, is_active, has_vat, vat_type, has_payroll) " .
                "VALUES (910099, 'W02-EXPORT-FORMULA', 'Temporary fixture', 1, 0, NULL, 0)"
            );
            $stmt->execute();
        }

        $originals = [
            'task' => $db->query('SELECT title FROM tasks WHERE id = 910001')->fetch_assoc()['title'],
            'client' => $db->query('SELECT name FROM clients WHERE id = 910001')->fetch_assoc()['name'],
            'partner' => $db->query('SELECT fullname FROM partners WHERE id = 910001')->fetch_assoc()['fullname'],
            'professional' => $db->query('SELECT fullname FROM active_professionals WHERE id = 910099')->fetch_assoc()['fullname'],
        ];

        try {
            $updates = [
                ['UPDATE tasks SET title = ? WHERE id = 910001', '=1+1'],
                ['UPDATE clients SET name = ? WHERE id = 910001', '+SUM(1,1)'],
                ['UPDATE partners SET fullname = ? WHERE id = 910001', '@SUM(1,1)'],
                ['UPDATE active_professionals SET fullname = ? WHERE id = 910099', '=1+1'],
            ];
            foreach ($updates as [$sql, $value]) {
                $stmt = $db->prepare($sql);
                $stmt->bind_param('s', $value);
                $stmt->execute();
            }

            $taskExport = $this->request('/exports/export_tasks_excel.php');
            $clientExport = $this->request('/exports/export_clients_excel.php');
            $partnerExport = $this->request('/exports/export_analysis_partners_excel.php?partner_id=910001');
            $professionalExport = $this->request('/exports/export_active_professionals_excel.php');

            self::assertXlsxCellIsLiteralText($taskExport['body'], '=1+1');
            self::assertStringContainsString('&#039;+SUM(1,1)', $clientExport['body']);
            self::assertStringContainsString('&#039;@SUM(1,1)', $partnerExport['body']);
            self::assertXlsxCellIsLiteralText($professionalExport['body'], '=1+1');
        } finally {
            $restore = [
                ['UPDATE tasks SET title = ? WHERE id = 910001', $originals['task']],
                ['UPDATE clients SET name = ? WHERE id = 910001', $originals['client']],
                ['UPDATE partners SET fullname = ? WHERE id = 910001', $originals['partner']],
                ['UPDATE active_professionals SET fullname = ? WHERE id = 910099', $originals['professional']],
            ];
            foreach ($restore as [$sql, $value]) {
                $stmt = $db->prepare($sql);
                $stmt->bind_param('s', $value);
                $stmt->execute();
            }
            if ($professionalBefore === null) {
                $db->query('DELETE FROM active_professionals WHERE id = 910099');
            }
            $db->close();
        }
    }

    public function testActiveProfessionalExportsRejectArrayVatTypeFilter(): void
    {
        $excel = $this->request('/exports/export_active_professionals_excel.php?vat_type%5B%5D=fixture');
        $pdf = $this->request('/exports/export_active_professionals_pdf.php?vat_type%5B%5D=fixture');

        self::assertSame(400, $excel['status']);
        self::assertSame(400, $pdf['status']);
    }

    private function request(string $path): array
    {
        $cookie = $this->login();
        $context = stream_context_create(['http' => [
            'method' => 'GET',
            'header' => 'Cookie: ' . $cookie,
            'ignore_errors' => true,
            'follow_location' => 0,
        ]]);
        $body = file_get_contents(rtrim((string) getenv('CRM_BASE_URL'), '/') . $path, false, $context);
        $status = 0;
        $responseHeaders = [];
        foreach ($http_response_header ?? [] as $header) {
            if (preg_match('/^HTTP\/\S+\s+(\d+)/', $header, $matches)) {
                $status = (int) $matches[1];
            } elseif (str_contains($header, ':')) {
                [$name, $value] = explode(':', $header, 2);
                $responseHeaders[strtolower(trim($name))] = trim($value);
            }
        }

        return ['status' => $status, 'body' => $body ?: '', 'headers' => $responseHeaders];
    }

    private function login(): string
    {
        $context = stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => 0]]);
        file_get_contents(rtrim((string) getenv('CRM_BASE_URL'), '/') . '/login.php', false, $context);
        $cookie = '';
        $token = '';
        foreach ($http_response_header ?? [] as $header) {
            if (stripos($header, 'Set-Cookie: PHPSESSID=') === 0) {
                $cookie = explode(';', trim(substr($header, strlen('Set-Cookie: '))))[0];
            }
        }
        $pageContext = stream_context_create(['http' => [
            'method' => 'GET',
            'header' => 'Cookie: ' . $cookie,
            'ignore_errors' => true,
            'follow_location' => 0,
        ]]);
        $page = file_get_contents(rtrim((string) getenv('CRM_BASE_URL'), '/') . '/login.php', false, $pageContext);
        if (preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $page ?: '', $matches)) {
            $token = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        $post = http_build_query([
            'username' => 'w01-fake-user',
            'password' => 'W01-Fictional-Password-2026',
            '_csrf_token' => $token,
        ]);
        $loginContext = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Cookie: $cookie\r\nContent-Type: application/x-www-form-urlencoded",
            'content' => $post,
            'ignore_errors' => true,
            'follow_location' => 0,
        ]]);
        file_get_contents(rtrim((string) getenv('CRM_BASE_URL'), '/') . '/login.php', false, $loginContext);
        foreach ($http_response_header ?? [] as $header) {
            if (stripos($header, 'Set-Cookie: PHPSESSID=') === 0) {
                $cookie = explode(';', trim(substr($header, strlen('Set-Cookie: '))))[0];
            }
        }

        return $cookie;
    }

    private static function assertXlsxDoesNotContain(string $contents, string $needle): void
    {
        $values = implode("\n", array_map(
            static fn(array $row): string => implode("\n", array_map('strval', $row)),
            self::xlsxRows($contents)
        ));
        self::assertStringNotContainsString($needle, $values);
    }

    private static function xlsxRows(string $contents): array
    {
        require_once CRM_TEST_APP_ROOT . '/vendor/autoload.php';
        $path = tempnam(sys_get_temp_dir(), 'w02-export-');
        file_put_contents($path, $contents);
        try {
            return \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet()->toArray();
        } finally {
            unlink($path);
        }
    }

    private static function extractPdfText(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'w02-task-pdf-');
        try {
            file_put_contents($path, $contents);
            exec('pdftotext -layout ' . escapeshellarg($path) . ' -', $lines, $status);
            self::assertSame(0, $status);
            return implode("\n", $lines);
        } finally {
            unlink($path);
        }
    }

    private static function assertXlsxCellIsLiteralText(string $contents, string $expected): void
    {
        require_once CRM_TEST_APP_ROOT . '/vendor/autoload.php';
        $path = tempnam(sys_get_temp_dir(), 'w02-formula-');
        file_put_contents($path, $contents);
        try {
            $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
            $found = false;
            foreach ($sheet->getRowIterator() as $row) {
                foreach ($row->getCellIterator() as $cell) {
                    if ($cell->getValue() === $expected) {
                        self::assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $cell->getDataType());
                        $found = true;
                    }
                }
            }
            self::assertTrue($found, 'The export should preserve the original text value.');
        } finally {
            unlink($path);
        }
    }
}
