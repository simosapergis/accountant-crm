<?php
declare(strict_types=1);

function crm_client_categories(): array
{
    return ['Ιδιώτης', 'Ατομική Επιχείρηση', 'Εταιρεία'];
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
