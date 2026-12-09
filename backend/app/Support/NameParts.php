<?php

namespace App\Support;

final class NameParts
{
    /**
     * @return array{first_name:string, middle_name:?string, last_name:string, suffix:?string}
     */
    public static function split(string $name): array
    {
        $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $suffixes = ['jr.' => 'Jr.', 'sr.' => 'Sr.', 'ii' => 'II', 'iii' => 'III', 'iv' => 'IV', 'v' => 'V'];
        $suffix = null;

        if (count($parts) > 1 && isset($suffixes[strtolower(end($parts))])) {
            $suffix = $suffixes[strtolower((string) array_pop($parts))];
        }

        $firstName = array_shift($parts) ?? 'Unknown';
        $lastName = count($parts) > 0 ? array_pop($parts) : $firstName;

        return [
            'first_name' => $firstName,
            'middle_name' => $parts === [] ? null : implode(' ', $parts),
            'last_name' => $lastName,
            'suffix' => $suffix,
        ];
    }

    public static function compose(?string $firstName, ?string $middleName, ?string $lastName, ?string $suffix): string
    {
        $parts = array_values(array_filter(
            [$firstName, $middleName, $lastName, $suffix],
            static fn (?string $part): bool => $part !== null && trim($part) !== '',
        ));

        if ($firstName !== null && $firstName === $lastName && $middleName === null && $suffix === null) {
            return $firstName;
        }

        return implode(' ', $parts);
    }
}
