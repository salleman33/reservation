<?php

/**
 * Give a known type to the values read from the database, the session or a form
 */
class PluginReservationValue
{
    /**
     * @return int 0 if the value is not a number
     */
    public static function toInt(mixed $value): int
    {
        return is_numeric($value) || is_bool($value) ? (int) $value : 0;
    }

    /**
     * @return string an empty string if the value is not a single value
     */
    public static function toString(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    public static function toNullableInt(mixed $value): ?int
    {
        return $value === null ? null : self::toInt($value);
    }

    public static function toNullableString(mixed $value): ?string
    {
        return $value === null ? null : self::toString($value);
    }

    /**
     * @return array<mixed> an empty array if the value is not an array
     */
    public static function toArray(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
