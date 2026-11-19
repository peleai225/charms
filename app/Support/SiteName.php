<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Nom de la boutique : réglage « Nom du site » du back-office (Paramètres → Général),
 * sinon APP_NAME de l'instance, sinon « Boutique ».
 */
class SiteName
{
    public static function get(): string
    {
        $name = trim((string) Setting::get('site_name', ''));
        if ($name !== '') {
            return $name;
        }

        $appName = trim((string) config('app.name', ''));

        return $appName !== '' && $appName !== 'Laravel' ? $appName : 'Boutique';
    }
}
