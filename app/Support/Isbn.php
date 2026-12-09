<?php

namespace App\Support;

/**
 * Normalisation des codes-barres de livres.
 *
 * Le code-barres imprimé sur un livre (EAN-13 en 978/979) est son ISBN-13 :
 * on stocke donc l'ISBN dans la colonne `barcode`, sans tirets ni espaces.
 */
class Isbn
{
    /**
     * Nettoie un code saisi ou scanné. Un code « en forme d'ISBN »
     * (chiffres, tirets, espaces, X final) est débarrassé de ses séparateurs,
     * et un ISBN-10 valide est converti en ISBN-13. Tout autre code est
     * seulement « trimé », pour ne pas altérer les codes-barres non-livres.
     */
    public static function normalize(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        $code = trim($code);
        if ($code === '') {
            return null;
        }

        if (! preg_match('/^[0-9][0-9\s\-]*[0-9Xx]$/', $code)) {
            return $code;
        }

        $compact = strtoupper(preg_replace('/[\s\-]/', '', $code));

        if (strlen($compact) === 10 && self::isValidIsbn10($compact)) {
            return self::isbn10To13($compact);
        }

        return $compact;
    }

    /** Le code a-t-il le préfixe d'un ISBN-13 (978/979) ? */
    public static function looksLikeIsbn13(string $code): bool
    {
        return (bool) preg_match('/^97[89][0-9]{10}$/', $code);
    }

    public static function isValidIsbn13(string $code): bool
    {
        if (! preg_match('/^[0-9]{13}$/', $code)) {
            return false;
        }

        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $code[$i] * ($i % 2 === 0 ? 1 : 3);
        }

        return (10 - $sum % 10) % 10 === (int) $code[12];
    }

    public static function isValidIsbn10(string $code): bool
    {
        if (! preg_match('/^[0-9]{9}[0-9X]$/', $code)) {
            return false;
        }

        $sum = 0;
        for ($i = 0; $i < 10; $i++) {
            $digit = $code[$i] === 'X' ? 10 : (int) $code[$i];
            $sum += $digit * (10 - $i);
        }

        return $sum % 11 === 0;
    }

    public static function isbn10To13(string $isbn10): string
    {
        $base = '978'.substr($isbn10, 0, 9);
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $base[$i] * ($i % 2 === 0 ? 1 : 3);
        }

        return $base.((10 - $sum % 10) % 10);
    }
}
