<?php

declare(strict_types=1);

namespace Jpz\Stores\Hours;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Converte gli orari dei negozi (testo libero del back office, uno per giorno)
 * in fasce orarie per i dati strutturati.
 *
 * Il back office salva gli orari come array JSON di 7 stringhe, da lunedì a
 * domenica, ad esempio "09:00 - 12:30 / 15:30 - 19:30". Si riconoscono le fasce
 * "HH:MM - HH:MM" (anche con il punto o l'apostrofo al posto dei due punti);
 * un giorno vuoto o senza fasce leggibili è considerato chiuso.
 */
final class OpeningHoursParser
{
    /** Giorni nell'ordine del back office, come URL schema.org. */
    public const DAYS = [
        'https://schema.org/Monday',
        'https://schema.org/Tuesday',
        'https://schema.org/Wednesday',
        'https://schema.org/Thursday',
        'https://schema.org/Friday',
        'https://schema.org/Saturday',
        'https://schema.org/Sunday',
    ];

    private const RANGE_PATTERN = '/(\d{1,2})(?:[:.\']?(\d{2}))?\s*(?:-|–|—|alle|to|bis)\s*(\d{1,2})(?:[:.\']?(\d{2}))?/u';

    /**
     * @param string $json valore del campo `hours` del negozio
     *
     * @return list<string> 7 righe di testo, vuote se mancano
     */
    public function decode(string $json): array
    {
        $days = json_decode($json, true);
        $days = is_array($days) ? array_values($days) : [];
        $lines = [];
        for ($i = 0; $i < 7; ++$i) {
            $value = $days[$i] ?? '';
            // Alcune versioni salvano ogni giorno come array di una stringa.
            if (is_array($value)) {
                $value = implode(' / ', array_filter(array_map('strval', $value)));
            }
            $lines[] = trim((string) $value);
        }

        return $lines;
    }

    /**
     * @param list<string> $lines righe da decode()
     *
     * @return list<array{dayOfWeek: string, opens: string, closes: string}>
     */
    public function toSpecifications(array $lines): array
    {
        $specifications = [];
        foreach (self::DAYS as $index => $day) {
            foreach ($this->parseRanges($lines[$index] ?? '') as [$opens, $closes]) {
                $specifications[] = ['dayOfWeek' => $day, 'opens' => $opens, 'closes' => $closes];
            }
        }

        return $specifications;
    }

    /**
     * @return list<array{0: string, 1: string}> fasce [apertura, chiusura] in formato HH:MM
     */
    public function parseRanges(string $line): array
    {
        if ($line === '' || !preg_match_all(self::RANGE_PATTERN, $line, $matches, PREG_SET_ORDER)) {
            return [];
        }

        $ranges = [];
        foreach ($matches as $match) {
            $opens = $this->time($match[1], $match[2] ?? '');
            $closes = $this->time($match[3], $match[4] ?? '');
            if ($opens !== null && $closes !== null && $opens < $closes) {
                $ranges[] = [$opens, $closes];
            }
        }

        return $ranges;
    }

    private function time(string $hours, string $minutes): ?string
    {
        $h = (int) $hours;
        $m = $minutes === '' ? 0 : (int) $minutes;
        if ($h > 24 || $m > 59 || ($h === 24 && $m > 0)) {
            return null;
        }

        return sprintf('%02d:%02d', $h, $m);
    }
}
