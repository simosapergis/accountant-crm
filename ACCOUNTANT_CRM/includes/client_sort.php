<?php

const CRM_CLIENT_SORT_EXPRESSIONS = [
    'name' => 'c.name',
    'afm' => 'c.afm',
    'category' => 'CAST(c.category AS CHAR)',
    'phone' => 'c.phone',
    'email' => 'c.email',
    'partner' => 'partner_name',
    'active' => 'CASE WHEN c.has_professional_profile = 1 THEN c.professional_is_active END',
    'start_date' => 'c.professional_start_date',
    'end_date' => 'c.professional_end_date',
    'payroll' => 'CASE WHEN c.has_professional_profile = 1 THEN c.professional_has_payroll END',
    'fees' => 'total_fees',
    'collected' => 'total_collected',
    'balance' => '(COALESCE(SUM(t.fee), 0) - COALESCE(SUM(t.collected), 0))',
    'tasks' => 'task_count',
];

function crm_client_sort(mixed $field, mixed $direction): array
{
    if ($field === 'name_desc') {
        return ['name', 'desc'];
    }
    if (!is_string($field) || !isset(CRM_CLIENT_SORT_EXPRESSIONS[$field])) {
        return ['name', 'asc'];
    }
    if ($direction !== 'asc' && $direction !== 'desc') {
        $direction = in_array($field, ['balance', 'tasks'], true) ? 'desc' : 'asc';
    }

    return [$field, $direction];
}

function crm_client_order_by(string $field, string $direction): string
{
    $expression = CRM_CLIENT_SORT_EXPRESSIONS[$field];
    $sqlDirection = $direction === 'desc' ? 'DESC' : 'ASC';
    $tieBreakers = $field === 'name' ? 'c.id' : 'c.name, c.id';

    return " ORDER BY $expression $sqlDirection, $tieBreakers";
}
