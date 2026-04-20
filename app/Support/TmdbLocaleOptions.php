<?php

namespace App\Support;

/**
 * Häufige TMDB-API-Sprachcodes für Filament-Auswahlfelder.
 */
final class TmdbLocaleOptions
{
    /**
     * @return array<string, string> value => label (leer = global aus Konfiguration)
     */
    public static function forFilament(): array
    {
        return [
            '' => 'Standard (global: API-Schlüssel / .env)',
            'de-DE' => 'Deutsch',
            'en-US' => 'Englisch (USA)',
            'en-GB' => 'Englisch (UK)',
            'fr-FR' => 'Französisch',
            'es-ES' => 'Spanisch',
            'it-IT' => 'Italienisch',
            'nl-NL' => 'Niederländisch',
            'pl-PL' => 'Polnisch',
            'pt-BR' => 'Portugiesisch (Brasilien)',
            'ja-JP' => 'Japanisch',
            'ko-KR' => 'Koreanisch',
            'zh-CN' => 'Chinesisch (vereinfacht)',
        ];
    }
}
