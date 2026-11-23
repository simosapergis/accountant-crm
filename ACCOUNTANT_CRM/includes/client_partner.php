<?php
declare(strict_types=1);

function crm_client_partner_options(mysqli $db): array
{
    return array_column(
        $db->query('SELECT id, fullname FROM partners ORDER BY fullname, id')->fetch_all(MYSQLI_ASSOC),
        'fullname',
        'id'
    );
}

function crm_client_partner_is_valid(mixed $value, array $partners): bool
{
    return $value === '' || (is_string($value) && isset($partners[$value]));
}
