<?php

namespace App\Import;

/**
 * Loose Arabic text matching for the spreadsheet imports, where the same word
 * is spelled several ways ("الأدبي" / "الادبي", "الظاهرية" / "الظاهريه").
 */
final class ArabicText
{
    /** Hamza forms of alef to ا, ة to ه, ى to ي, Arabic-Indic digits to 0-9, and no diacritics or tatweel. */
    public static function normalize(?string $text): string
    {
        $text = self::digits((string) $text);
        $text = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $text);

        return strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ة' => 'ه', 'ى' => 'ي']);
    }

    /** "حوالي ٢ سنوات" -> "حوالي 2 سنوات". */
    public static function digits(?string $text): string
    {
        return strtr((string) $text, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
    }

    /** The normalized words of $text, each without a leading "ال", "وال", "بال", "فال", "كال" or "لل". */
    public static function words(?string $text): array
    {
        $words = preg_split('/[^\p{L}]+/u', self::normalize($text), -1, PREG_SPLIT_NO_EMPTY);

        return array_map(fn (string $word) => preg_replace('/^(?:وال|بال|فال|كال|ال|لل)(?=\p{L}{2})/u', '', $word), $words);
    }

    /**
     * Whether any of $words starts with one of $keywords, also after a leading
     * "و" ("and"). A keyword ending in "$" must be the whole word instead.
     *
     * @param string[] $words from words()
     */
    public static function anyWordStartsWith(array $words, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            $whole = str_ends_with($keyword, '$');
            $keyword = self::normalize(rtrim($keyword, '$'));
            foreach ($words as $word) {
                foreach ([$word, preg_replace('/^و/u', '', $word)] as $candidate) {
                    if ($whole ? $candidate === $keyword : str_starts_with($candidate, $keyword)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Whether $phrase appears in $text as whole words, optionally with "و" or
     * "ب" glued on the front: "رام الله" is in "نابلس / رام الله" and in
     * "كلية المرأة برام الله", but "تل" is not in "طولكرم".
     */
    public static function containsPhrase(?string $text, string $phrase): bool
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', self::normalize($phrase), -1, PREG_SPLIT_NO_EMPTY);
        if (! $words) {
            return false;
        }
        $pattern = implode('[^\p{L}\p{N}]+', array_map(fn (string $word) => preg_quote($word, '/'), $words));

        return (bool) preg_match('/(?<![\p{L}\p{N}])[وب]?' . $pattern . '(?![\p{L}\p{N}])/u', self::normalize($text));
    }
}
