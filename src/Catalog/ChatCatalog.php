<?php

namespace App\Catalog;

use App\Core\DB;
use App\Import\ArabicText;

/**
 * The site's public catalog as compact text, for the chat assistant's
 * prompt: universities, majors and where they're offered, scholarships, and
 * transport fares. Built from the same data as /js/data.js, so the
 * assistant sees exactly what the pages show.
 *
 * It's sent with every message, so it's kept short: universities are
 * referred to by number, and the per-village fares are only included for
 * villages the student has named in the conversation.
 *
 * Only public catalog data goes in here. Nothing about users (accounts,
 * profiles, test results) is ever included: this text is sent to an outside
 * AI service with every chat message.
 */
final class ChatCatalog
{
    /** @param string[] $studentMessages what the student wrote so far, to find the villages they mention */
    public static function text(array $studentMessages = []): string
    {
        $universities = NextStepCatalog::universities();

        return implode("\n\n", [
            self::universitiesSection($universities),
            self::majorsSection(),
            self::scholarshipsSection(),
            self::transportSection($universities, implode("\n", $studentMessages)),
        ]);
    }

    private static function universitiesSection(array $universities): string
    {
        $lines = ['## Universities and colleges ([number] name - city - type - website - description)'];
        foreach ($universities as $u) {
            $lines[] = "[{$u['id']}] " . self::join([$u['name'], $u['city'], $u['type'], $u['website'], $u['summary']]);
        }

        return implode("\n", $lines);
    }

    private static function majorsSection(): string
    {
        $streamLabels = array_column(NextStepCatalog::streams(), 'label', 'id');

        $lines = [
            '## Majors, grouped by field',
            'Each line: major (degree, when not a bachelor\'s) | Tawjihi branches that can apply | duration | careers | description: then each place offering it as [university number] price per credit hour, credit hours, admission average (whatever is known).',
        ];

        $byCategory = [];
        foreach (NextStepCatalog::majors() as $m) {
            $byCategory[$m['category']][] = $m;
        }

        foreach ($byCategory as $category => $majors) {
            $lines[] = "### {$category}";
            foreach ($majors as $m) {
                $branches = count($m['streams']) === count($streamLabels)
                    ? 'كل الفروع'
                    : implode('، ', array_map(fn ($id) => $streamLabels[$id] ?? $id, $m['streams']));
                // The import's own summaries only repeat the degree and the number of places.
                $summary = str_contains($m['summary'], ' · متاح في ') ? null : $m['summary'];

                $offerings = array_map(fn (array $o) => "[{$o['university']}] " . implode('، ', array_filter([
                    $o['price'] !== null ? self::number($o['price']) . ($o['currency'] === 'ILS' ? ' شيكل' : ' دينار') : null,
                    $o['hours'] ? "{$o['hours']} ساعة" : null,
                    $o['admissionAverage'] !== null ? 'معدل ' . self::number($o['admissionAverage']) : null,
                ])), $m['offerings']);

                $lines[] = '- ' . implode(' | ', array_filter([
                    $m['name'],
                    $branches,
                    $m['duration'],
                    $m['careers'] ? implode('، ', $m['careers']) : null,
                    $summary,
                ])) . ': ' . implode('؛ ', $offerings);
            }
        }

        return implode("\n", $lines);
    }

    private static function scholarshipsSection(): string
    {
        $lines = ['## Scholarships and discounts (name - discount - details)'];
        foreach (DB::select('SELECT * FROM `scholarships` ORDER BY `id`') as $s) {
            $details = $s['description'] === $s['name'] ? null : $s['description'];
            $lines[] = '- ' . self::join([
                $s['name'],
                $s['discount_percentage'] !== null ? 'خصم ' . self::number((float) $s['discount_percentage']) . '%' : null,
                $details,
                $s['eligibility_notes'],
            ]);
        }

        return implode("\n", $lines);
    }

    private static function transportSection(array $universities, string $studentText): string
    {
        $inCity = (float) config('nextstep.transport.in_city_fare');
        $routes = NextStepCatalog::cityRoutes();
        $universityCities = array_values(array_unique(array_filter(array_column($universities, 'city'))));
        $villages = NextStepCatalog::villages();

        $lines = [
            '## Transport (one-way fares in shekels, from the site\'s transport calculator)',
            'Each line: where the student lives, then the total one-way fare to a university in each city. A university counts as being in its city (see the universities list), so this is the whole fare: give it as it is and never add anything to it. A city missing from a line has no fare on the site.',
            sprintf(
                'How the site computes it: from a village, its fare to its own city first; then %s inside the same city, or the fare between the two cities.',
                self::number($inCity)
            ),
            sprintf(
                'The site knows %d villages. Lines are only listed below for the cities and for villages the student has named; if they live in a village that has no line, ask them which village, or tell them to use the transport calculator on the site.',
                count($villages)
            ),
        ];

        // Worked out here, the same way as getTransportCost() in /js/data.js,
        // because small models get the sums wrong.
        $homes = array_map(fn ($city) => ['label' => $city, 'city' => $city, 'price' => 0.0], NextStepCatalog::cities());
        foreach ($villages as $v) {
            if (ArabicText::containsPhrase($studentText, $v['name'])) {
                $homes[] = ['label' => "{$v['name']} (قرية في {$v['city']})", 'city' => $v['city'], 'price' => (float) $v['price']];
            }
        }

        foreach ($homes as $home) {
            $fares = [];
            foreach ($universityCities as $city) {
                $leg = $city === $home['city']
                    ? $inCity
                    : ($routes["{$home['city']}|$city"] ?? $routes["$city|{$home['city']}"] ?? null);
                if ($leg !== null) {
                    $fares[] = "$city " . self::number($home['price'] + $leg);
                }
            }
            if ($fares) {
                $lines[] = "- {$home['label']}: " . implode('، ', $fares);
            }
        }

        return implode("\n", $lines);
    }

    /** The non-empty parts, separated by " - ". */
    private static function join(array $parts): string
    {
        $parts = array_filter(array_map(fn ($p) => trim((string) $p), $parts), fn ($p) => $p !== '');

        return implode(' - ', $parts);
    }

    /** 65.0 -> "65", 12.5 -> "12.5" */
    private static function number(float|int $n): string
    {
        return rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
    }
}
