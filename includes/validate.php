<?php
/** Input validation. Each function returns a clean value or throws ApiError. */
declare(strict_types=1);

function text_field(array $in, string $key, string $label, int $max, int $min = 0): string
{
    $v = str($in, $key);
    if (!mb_check_encoding($v, 'UTF-8')) throw new ApiError("$label: karaktere të pavlefshme.", 422, ['field' => $key]);
    $v = (string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $v);
    if ($v === '' && $min > 0) throw new ApiError("$label: plotëso këtë fushë.", 422, ['field' => $key]);
    if ($min > 0 && mb_strlen($v) < $min) throw new ApiError("$label: shkruaj të paktën $min karaktere.", 422, ['field' => $key]);
    if (mb_strlen($v) > $max) throw new ApiError("$label: lejohen deri në $max karaktere.", 422, ['field' => $key]);
    return $v;
}

function name_field(array $in): string
{
    return (string)preg_replace('/\s+/u', ' ', text_field($in, 'name', 'Emri', 120, 2));
}

function email_field(array $in, bool $required = true): ?string
{
    $v = strtolower(str($in, 'email'));
    if ($v === '' && !$required) return null;
    if (strlen($v) > 190 || !filter_var($v, FILTER_VALIDATE_EMAIL)) {
        throw new ApiError('Shkruaj një email të vlefshëm, p.sh. emri@shembull.com.', 422, ['field' => 'email']);
    }
    return $v;
}

function phone_field(array $in, bool $required = false): string
{
    $v = str($in, 'phone');
    if ($v === '' && !$required) return '';
    $digits = strlen((string)preg_replace('/\D/', '', $v));
    if (!preg_match('#^\+?[0-9 ()/.\-]{6,28}$#', $v) || $digits < 6 || $digits > 15) {
        throw new ApiError('Shkruaj një numër telefoni të vlefshëm, p.sh. +383 44 123 456.', 422, ['field' => 'phone']);
    }
    return $v;
}

/** Passwords are never trimmed or changed. */
function raw_password(array $in, string $key): string
{
    return is_string($in[$key] ?? null) ? $in[$key] : '';
}

function valid_password(string $pw, string $field = 'password'): string
{
    if (mb_strlen($pw) < 8) throw new ApiError('Fjalëkalimi duhet të ketë të paktën 8 karaktere.', 422, ['field' => $field]);
    // bcrypt ignores everything after 72 bytes
    if (strlen($pw) > 72 || str_contains($pw, "\0")) throw new ApiError('Fjalëkalimi është shumë i gjatë.', 422, ['field' => $field]);
    return $pw;
}

function is_date(string $v): bool
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
    return $d !== false && $d->format('Y-m-d') === $v && $v >= '2000-01-01' && $v <= '2100-12-31';
}

function date_field(array $in, string $key, string $label, bool $required = true): ?string
{
    $v = str($in, $key);
    if ($v === '' && !$required) return null;
    if (!is_date($v)) throw new ApiError("$label: zgjidh një datë të vlefshme.", 422, ['field' => $key]);
    return $v;
}

function money_field(array $in, string $key, string $label): string
{
    $v = str_replace(',', '.', str($in, $key));
    if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $v)) {
        throw new ApiError("$label: shkruaj një shumë, p.sh. 25 ose 25.50.", 422, ['field' => $key]);
    }
    return number_format((float)$v, 2, '.', '');
}
