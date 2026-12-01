<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

final class DecimalAmount
{
    public static function normalize(string $value, int $scale = 9): string
    {
        if (! preg_match('/^\d+(?:\.\d{1,'.$scale.'})?$/', $value)) {
            throw new InvalidArgumentException('Invalid decimal amount.');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $whole = ltrim($whole, '0') ?: '0';
        if (strlen($whole) > 15) {
            throw new InvalidArgumentException('Decimal amount exceeds supported precision.');
        }
        return $whole.'.'.str_pad($fraction, $scale, '0');
    }

    public static function compare(string $left, string $right, int $scale = 9): int
    {
        $a = self::minor(self::normalize($left, $scale), $scale);
        $b = self::minor(self::normalize($right, $scale), $scale);
        return self::compareInteger($a, $b);
    }

    public static function add(string $left, string $right, int $scale = 9): string
    {
        $sum = self::addInteger(self::minor(self::normalize($left, $scale), $scale), self::minor(self::normalize($right, $scale), $scale));
        return self::fromMinor($sum, $scale);
    }

    public static function subtract(string $left, string $right, int $scale = 9): string
    {
        $a = self::minor(self::normalize($left, $scale), $scale);
        $b = self::minor(self::normalize($right, $scale), $scale);
        if (self::compareInteger($a, $b) < 0) {
            throw new InvalidArgumentException('Decimal subtraction cannot produce a negative amount.');
        }
        return self::fromMinor(self::subtractInteger($a, $b), $scale);
    }

    public static function divideByInteger(string $value, int $divisor, int $scale = 9): string
    {
        if ($divisor < 1) {
            throw new InvalidArgumentException('Divisor must be a positive integer.');
        }
        $digits = self::minor(self::normalize($value, $scale), $scale);
        $remainder = 0;
        $quotient = '';
        for ($i = 0, $length = strlen($digits); $i < $length; $i++) {
            $current = ($remainder * 10) + (int) $digits[$i];
            $quotient .= (string) intdiv($current, $divisor);
            $remainder = $current % $divisor;
        }
        return self::fromMinor(ltrim($quotient, '0') ?: '0', $scale);
    }

    public static function multiply(string $left, string $right, int $scale = 9): string
    {
        $a = self::normalize($left, $scale);
        $b = self::normalize($right, $scale);
        $aDigits = str_replace('.', '', $a);
        $bDigits = str_replace('.', '', $b);
        $product = self::multiplyInteger($aDigits, $bDigits);
        $productScale = $scale * 2;
        if ($productScale > $scale) {
            $product = str_pad($product, $productScale + 1, '0', STR_PAD_LEFT);
            $product = substr($product, 0, -($productScale - $scale));
        }
        return self::fromMinor($product, $scale);
    }

    private static function minor(string $value, int $scale): string
    {
        return str_replace('.', '', self::normalize($value, $scale));
    }

    private static function fromMinor(string $value, int $scale): string
    {
        $value = str_pad(ltrim($value, '0') ?: '0', $scale + 1, '0', STR_PAD_LEFT);
        return substr($value, 0, -$scale).'.'.substr($value, -$scale);
    }

    private static function compareInteger(string $a, string $b): int
    {
        $a = ltrim($a, '0') ?: '0';
        $b = ltrim($b, '0') ?: '0';
        return strlen($a) <=> strlen($b) ?: strcmp($a, $b);
    }

    private static function addInteger(string $a, string $b): string
    {
        $i = strlen($a) - 1; $j = strlen($b) - 1; $carry = 0; $out = '';
        while ($i >= 0 || $j >= 0 || $carry) {
            $sum = ($i >= 0 ? (int) $a[$i--] : 0) + ($j >= 0 ? (int) $b[$j--] : 0) + $carry;
            $out = (string) ($sum % 10).$out; $carry = intdiv($sum, 10);
        }
        return ltrim($out, '0') ?: '0';
    }

    private static function subtractInteger(string $a, string $b): string
    {
        $i = strlen($a) - 1; $j = strlen($b) - 1; $borrow = 0; $out = '';
        while ($i >= 0) {
            $digit = (int) $a[$i--] - $borrow - ($j >= 0 ? (int) $b[$j--] : 0);
            $borrow = $digit < 0 ? 1 : 0;
            if ($borrow) $digit += 10;
            $out = (string) $digit.$out;
        }
        return ltrim($out, '0') ?: '0';
    }

    private static function multiplyInteger(string $a, string $b): string
    {
        $result = array_fill(0, strlen($a) + strlen($b), 0);
        for ($i = strlen($a) - 1; $i >= 0; $i--) {
            for ($j = strlen($b) - 1; $j >= 0; $j--) {
                $position = $i + $j + 1;
                $result[$position] += ((int) $a[$i]) * ((int) $b[$j]);
            }
        }
        for ($i = count($result) - 1; $i > 0; $i--) {
            $result[$i - 1] += intdiv($result[$i], 10);
            $result[$i] %= 10;
        }
        return ltrim(implode('', $result), '0') ?: '0';
    }
}
