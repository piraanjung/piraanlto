<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'key',
        'value',
    ];

    public static function getValue(string $key, mixed $default = null): mixed
    {
        $record = static::query()->find($key);

        return $record !== null ? $record->value : $default;
    }

    public static function getBool(string $key, bool $default = false): bool
    {
        $value = static::getValue($key);
        if ($value === null) {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public static function setValue(string $key, string|int|bool|null $value): void
    {
        $stored = is_bool($value) ? ($value ? '1' : '0') : ($value === null ? null : (string) $value);

        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $stored]
        );
    }
}
