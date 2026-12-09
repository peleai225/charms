<?php

namespace App\Rules;

use App\Support\Isbn;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Vérifie la clé de contrôle des codes 978/979 (ISBN-13).
 * Les autres codes-barres (papeterie, articles divers) ne sont pas contrôlés.
 */
class ValidIsbn implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! Isbn::looksLikeIsbn13($value)) {
            return;
        }

        if (! Isbn::isValidIsbn13($value)) {
            $fail('Cet ISBN est invalide (clé de contrôle incorrecte). Vérifiez la saisie.');
        }
    }
}
