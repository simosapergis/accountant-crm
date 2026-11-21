<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class ClientCategoriesTest extends TestCase
{
    protected function setUp(): void
    {
        $helper = CRM_TEST_APP_ROOT . '/includes/client_categories.php';
        self::assertFileExists($helper);
        require_once $helper;
    }

    public function testOnlyApprovedCategoriesCanBeSelectedForNewClients(): void
    {
        $categories = ['Ιδιώτης', 'Ατομική Επιχείρηση', 'Εταιρεία'];
        self::assertSame($categories, crm_client_categories());
        foreach ($categories as $category) {
            self::assertTrue(crm_client_category_is_valid($category));
            self::assertSame($category, crm_client_category_normalize($category));
        }
        foreach (['', 'Επιχείρηση', 'Λοιπά', 'Unknown', '<script>'] as $category) {
            self::assertFalse(crm_client_category_is_valid($category));
        }
    }

    public function testLegacyImportsAndBookmarksUseTheApprovedCategoryMappings(): void
    {
        self::assertSame('Ατομική Επιχείρηση', crm_client_category_normalize('Επιχείρηση'));
        self::assertSame('Ατομική Επιχείρηση', crm_client_category_normalize('Ατομική επιχείρηση'));
        self::assertSame('Ιδιώτης', crm_client_category_normalize('Λοιπά'));
    }

    public function testUnknownCategoryIsNotSilentlyReclassifiedAsAPrivateClient(): void
    {
        self::assertSame('Unknown', crm_client_category_normalize('Unknown'));
        self::assertFalse(crm_client_category_is_valid(crm_client_category_normalize('Unknown')));
    }
}
