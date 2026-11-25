<?php
declare(strict_types=1);

const CRM_CLIENT_PRIVATE_CATEGORY = 'Ιδιώτης';
const CRM_CLIENT_PROFESSIONAL_CATEGORIES = ['Ατομική Επιχείρηση', 'Εταιρεία'];
const CRM_CLIENT_PROFESSIONAL_FILTER = 'professional';

function crm_client_categories(): array
{
    return [CRM_CLIENT_PRIVATE_CATEGORY, ...CRM_CLIENT_PROFESSIONAL_CATEGORIES];
}

function crm_add_client_category_filter(string $category, array &$conditions, array &$params): void
{
    if ($category === CRM_CLIENT_PROFESSIONAL_FILTER) {
        $conditions[] = 'c.category IN (?, ?)';
        array_push($params, ...CRM_CLIENT_PROFESSIONAL_CATEGORIES);
    } elseif ($category !== '') {
        $conditions[] = 'c.category = ?';
        $params[] = $category;
    }
}

function crm_client_category_is_valid(string $category): bool
{
    return in_array($category, crm_client_categories(), true);
}

/** Compatibility for old import files and filter URLs, not new form submissions. */
function crm_client_category_normalize(string $category): string
{
    return match (trim($category)) {
        'Επιχείρηση', 'Ατομική επιχείρηση' => 'Ατομική Επιχείρηση',
        'Λοιπά' => 'Ιδιώτης',
        default => trim($category),
    };
}
