<?php

function is_valid_date(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}

function is_valid_kenyan_phone_number(string $value): bool
{
    return preg_match('/^(?:0[17]\d{8}|\+254[17]\d{8})$/D', $value) === 1;
}
