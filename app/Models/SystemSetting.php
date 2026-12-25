<?php

namespace App\Models;

class SystemSetting extends BaseModel
{
    protected $guarded = ['id'];

    public static function getValue(string $key, ?string $default = null): ?string
    {
        $row = static::where('key', $key)->first();
        return $row?->value ?? $default;
    }

    public static function setValue(string $key, ?string $value): static
    {
        return static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public static function businessType(): string
    {
        return static::getValue('business_type', 'general') ?: 'general';
    }
}
