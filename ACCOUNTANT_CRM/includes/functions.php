<?php

function dbDateFromGreek($dateStr) {
    // από ηη/μμ/εεεε σε εεεε-μμ-ηη
    if (!$dateStr) return null;
    [$d, $m, $y] = explode('/', $dateStr);
    return "$y-$m-$d";
}

function greekDateFromDb($dateStr) {
    if (!is_string($dateStr) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $dateStr, $parts)) return '';
    if (!checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) return '';
    return $parts[3] . '-' . $parts[2] . '-' . $parts[1];
}

function formatMoney($amount) {
    return number_format((float)$amount, 2, ',', '.') . ' €';
}
