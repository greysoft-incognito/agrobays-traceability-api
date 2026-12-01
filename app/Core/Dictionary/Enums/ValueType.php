<?php

namespace App\Core\Dictionary\Enums;

enum ValueType: string
{
    case STRING = 'string';
    case NUMBER = 'number';
    case INTEGER = 'integer';
    case BOOLEAN = 'boolean';
    case DATE = 'date';
    case ENUM = 'enum';
    case FILE = 'file';

    /**
     * Whether a raw value fits this type, given the key's allowed options for enums.
     */
    public function accepts(mixed $value, array $options = []): bool
    {
        return match ($this) {
            self::STRING => is_string($value),
            self::NUMBER => is_int($value) || is_float($value),
            self::INTEGER => is_int($value),
            self::BOOLEAN => is_bool($value),
            self::DATE => is_string($value) && \DateTimeImmutable::createFromFormat('!Y-m-d', $value) !== false,
            self::ENUM => in_array($value, $options, true),
            self::FILE => is_null($value) || is_string($value),
        };
    }
}
