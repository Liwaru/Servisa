<?php

namespace App\Support;

class VehicleIcons
{
    private static ?array $mapping = null;

    private static ?array $logos = null;

    public static function mapping(): array
    {
        return self::$mapping ??= json_decode(file_get_contents(resource_path('data/vehicle-icons-map.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public static function normalize(?string $brand): string
    {
        $key = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $brand ?? '')));

        return self::mapping()['aliases'][$key] ?? $key;
    }

    public static function type(?string $type): string
    {
        $name = self::mapping()['types'][mb_strtolower(trim($type ?? ''))] ?? 'car-front';

        return is_file(resource_path('icons/lucide/'.$name.'.svg')) ? $name : 'car-front';
    }

    public static function logo(?string $brand): ?array
    {
        $slug = self::mapping()['brands'][self::normalize($brand)] ?? null;
        if (! $slug) {
            return null;
        }
        $file = resource_path('data/vehicle-brand-icons.json');
        self::$logos ??= is_file($file) ? (json_decode(file_get_contents($file), true)['icons'] ?? []) : [];
        $icon = self::$logos[$slug] ?? null;

        return $icon && ! empty($icon['body']) ? $icon + ['slug' => $slug] : null;
    }
}
