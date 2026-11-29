<?php
declare(strict_types=1);

namespace App\Core;

final class Phone
{
    /**
     * Normalize a DRC phone number to the canonical national format: 10 digits.
     * Examples: 0810000001, +243810000001 and 00243810000001 become 0810000001.
     */
    public static function normalize(mixed $value): ?string
    {
        $phone = preg_replace('/\D+/', '', trim((string) ($value ?? ''))) ?: '';
        if ($phone === '') {
            return null;
        }

        if (str_starts_with($phone, '00243')) {
            $phone = substr($phone, 5);
        } elseif (str_starts_with($phone, '243')) {
            $phone = substr($phone, 3);
        }

        if (strlen($phone) === 9 && $phone[0] !== '0') {
            $phone = '0' . $phone;
        }

        if (!preg_match('/^0\d{9}$/', $phone)) {
            throw new \InvalidArgumentException('Le numéro doit être au format national à 10 chiffres ou au format international +243XXXXXXXXX.');
        }

        return $phone;
    }
}
