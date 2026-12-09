<?php

namespace App\Catalog;

use App\Core\DB;

/**
 * The site's public catalog as compact text, for the chat assistant's
 * prompt: universities, majors and where they're offered, scholarships, and
 * transport fares. Built from the same data as /js/data.js, so the
 * assistant sees exactly what the pages show.
 *
 * Only public catalog data goes in here. Nothing about users (accounts,
 * profiles, test results) is ever included: this text is sent to an outside
 * AI service with every chat message.
 */
final class ChatCatalog
{
    private const COST_LABELS = ['low' => 'منخفضة', 'medium' => 'متوسطة', 'high' => 'مرتفعة'];

    public static function text(): string
    {
        $universities = NextStepCatalog::universities();
        $universityNames = array_column($universities, 'name', 'id');

        return implode("\n\n", [
            self::universitiesSection($universities),
            self::majorsSection($universityNames),
            self::scholarshipsSection(),
            self::transportSection(),
        ]);
    }

    private static function universitiesSection(array $universities): string
    {
        $lines = ['## Universities (name - city - type - website)'];
        foreach ($universities as $u) {
            $lines[] = '- ' . self::join([$u['name'], $u['city'], $u['type'], $u['website'], $u['summary']]);
        }

        return implode("\n", $lines);
    }

    private static function majorsSection(array $universityNames): string
    {
        $streamLabels = array_column(NextStepCatalog::streams(), 'label', 'id');
        $desireLabels = array_column(config('nextstep.desires'), 'label', 'id');

        $lines = [
            '## Majors',
            'Each major: name [field] - approximate minimum Tawjihi average - cost level - Tawjihi branches that can apply - duration - matching desires - careers - summary.',
            'Indented lines: the universities offering it, with the price per credit hour (Jordanian dinars), credit hours and admission average where known.',
        ];

        foreach (NextStepCatalog::majors() as $m) {
            $branches = count($m['streams']) === count($streamLabels)
                ? 'كل الفروع'
                : implode('، ', array_map(fn ($id) => $streamLabels[$id] ?? $id, $m['streams']));

            $lines[] = '- ' . self::join([
                "{$m['name']} [{$m['category']}]",
                $m['minGpa'] ? 'أقل معدل ' . self::number($m['minGpa']) : null,
                'التكلفة ' . (self::COST_LABELS[$m['cost']] ?? $m['cost']),
                "الفروع: $branches",
                $m['duration'] !== '' ? "المدة: {$m['duration']}" : null,
                $m['desires'] ? 'الميول: ' . implode('، ', array_map(fn ($id) => $desireLabels[$id] ?? $id, $m['desires'])) : null,
                $m['careers'] ? 'مهن: ' . implode('، ', $m['careers']) : null,
                $m['summary'],
            ]);

            foreach ($m['offerings'] as $o) {
                $lines[] = '  - ' . self::join([
                    $universityNames[$o['university']] ?? "university {$o['university']}",
                    $o['price'] !== null ? self::number($o['price']) . ' دينار للساعة' : null,
                    $o['hours'] ? "{$o['hours']} ساعة معتمدة" : null,
                    $o['admissionAverage'] !== null ? 'معدل القبول ' . self::number($o['admissionAverage']) : null,
                ]);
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

    private static function transportSection(): string
    {
        $inCity = (float) config('nextstep.transport.in_city_fare');
        $routes = NextStepCatalog::cityRoutes();
        $universityCities = array_values(array_unique(array_filter(array_column(NextStepCatalog::universities(), 'city'))));

        $lines = [
            '## Transport (one-way fares in shekels, from the site\'s transport calculator)',
            'Each line: where the student lives, then the total one-way fare to a university in each city. A university counts as being in its city (see the universities list), so this is the whole fare: give it as it is and never add anything to it. A city missing from a line has no fare on the site.',
            sprintf(
                'How the site computes it: from a village, its fare to its own city first; then %s inside the same city, or the fare between the two cities.',
                self::number($inCity)
            ),
        ];

        // Worked out here, the same way as getTransportCost() in /js/data.js,
        // because small models get the sums wrong.
        $homes = array_map(fn ($city) => ['label' => $city, 'city' => $city, 'price' => 0.0], NextStepCatalog::cities());
        foreach (NextStepCatalog::villages() as $v) {
            $homes[] = ['label' => "{$v['name']} (قرية في {$v['city']})", 'city' => $v['city'], 'price' => (float) $v['price']];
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
