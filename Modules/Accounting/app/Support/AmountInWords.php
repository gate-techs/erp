<?php

namespace Modules\Accounting\Support;

/** An amount written in words, for the printed vouchers. */
final class AmountInWords
{
    private const AR_ONES = ['', 'واحد', 'اثنان', 'ثلاثة', 'أربعة', 'خمسة', 'ستة', 'سبعة', 'ثمانية', 'تسعة', 'عشرة', 'أحد عشر', 'اثنا عشر',
        'ثلاثة عشر', 'أربعة عشر', 'خمسة عشر', 'ستة عشر', 'سبعة عشر', 'ثمانية عشر', 'تسعة عشر'];

    private const AR_TENS = ['', '', 'عشرون', 'ثلاثون', 'أربعون', 'خمسون', 'ستون', 'سبعون', 'ثمانون', 'تسعون'];

    private const AR_HUNDREDS = ['', 'مائة', 'مائتان', 'ثلاثمائة', 'أربعمائة', 'خمسمائة', 'ستمائة', 'سبعمائة', 'ثمانمائة', 'تسعمائة'];

    /** One, two, three to ten, eleven to ninety-nine, whole hundreds. */
    private const AR_SCALES = [
        1000000 => ['مليون', 'مليونان', 'ملايين', 'مليونًا', 'مليون'],
        1000 => ['ألف', 'ألفان', 'آلاف', 'ألفًا', 'ألف'],
    ];

    /** Currency => its unit, then its part, each with the forms above. */
    private const AR_CURRENCIES = [
        'KWD' => [
            ['دينار كويتي', 'ديناران كويتيان', 'دنانير كويتية', 'دينارًا كويتيًا', 'دينار كويتي'],
            ['فلس', 'فلسان', 'فلوس', 'فلسًا', 'فلس'],
        ],
    ];

    private const EN_ONES = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve',
        'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];

    private const EN_TENS = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

    private const EN_CURRENCIES = ['KWD' => ['Kuwaiti dinar', 'Kuwaiti dinars', 'fils']];

    //--------------------------------------------------
    public static function of(float $amount, string $currency, ?string $locale = null): string
    {
        $thousandths = (int) round(abs($amount) * 1000);
        $whole = intdiv($thousandths, 1000);
        $part = $thousandths % 1000;

        return ($locale ?? app()->getLocale()) === 'ar'
            ? self::arabic($whole, $part, $currency)
            : self::english($whole, $part, $currency);
    }

    //--------------------------------------------------
    private static function arabic(int $whole, int $part, string $currency): string
    {
        // Currencies without Arabic names keep their code and a part in figures
        if (! isset(self::AR_CURRENCIES[$currency])) {
            return 'فقط ' . (self::arabicNumber($whole) ?: 'صفر') . " {$currency}" . ($part ? sprintf(' و%03d/1000', $part) : '') . ' لا غير';
        }

        [$unit, $fraction] = self::AR_CURRENCIES[$currency];
        $texts = array_filter([$whole ? self::arabicCount($whole, $unit) : null, $part ? self::arabicCount($part, $fraction) : null]);

        return 'فقط ' . (implode(' و', $texts) ?: 'صفر ' . $unit[0]) . ' لا غير';
    }

    //--------------------------------------------------
    /** The number with what it counts, in the form Arabic gives it after this number. */
    private static function arabicCount(int $number, array $forms): string
    {
        $last = $number % 100;

        return match (true) {
            $number === 1 => $forms[0] . ' ' . self::AR_ONES[1],
            $number === 2 => $forms[1],
            $last >= 3 && $last <= 10 => self::arabicNumber($number) . ' ' . $forms[2],
            $last >= 11 => self::arabicNumber($number) . ' ' . $forms[3],
            default => self::beforeNoun(self::arabicNumber($number)) . ' ' . $forms[4],
        };
    }

    //--------------------------------------------------
    /** "ألفان" is "ألفا دينار", and "عشرون ألفًا" is "عشرون ألف دينار". */
    private static function beforeNoun(string $number): string
    {
        return preg_replace(['/(ألف|مليون|مائت)ان$/u', '/(ألف|مليون)ًا$/u'], ['$1ا', '$1'], $number);
    }

    //--------------------------------------------------
    private static function arabicNumber(int $number): string
    {
        $parts = [];
        foreach (self::AR_SCALES as $scale => $forms) {
            if ($count = intdiv($number, $scale)) {
                $parts[] = $count === 1 ? $forms[0] : self::arabicCount($count, $forms);
                $number %= $scale;
            }
        }

        $parts[] = self::AR_HUNDREDS[intdiv($number, 100)];
        $rest = $number % 100;
        if ($rest < 20) {
            $parts[] = self::AR_ONES[$rest];
        } else {
            $parts[] = self::AR_ONES[$rest % 10];
            $parts[] = self::AR_TENS[intdiv($rest, 10)];
        }

        return implode(' و', array_filter($parts));
    }

    //--------------------------------------------------
    private static function english(int $whole, int $part, string $currency): string
    {
        [$one, $many, $fraction] = self::EN_CURRENCIES[$currency] ?? [$currency, $currency, null];
        $texts = array_filter([
            $whole || ! $part ? (self::englishNumber($whole) ?: 'zero') . ' ' . ($whole === 1 ? $one : $many) : null,
            $part ? ($fraction ? self::englishNumber($part) . " {$fraction}" : sprintf('%03d/1000', $part)) : null,
        ]);

        return ucfirst(implode(' and ', $texts)) . ' only';
    }

    //--------------------------------------------------
    private static function englishNumber(int $number): string
    {
        foreach ([1000000 => 'million', 1000 => 'thousand', 100 => 'hundred'] as $scale => $name) {
            if ($number >= $scale) {
                return trim(self::englishNumber(intdiv($number, $scale)) . " {$name} " . self::englishNumber($number % $scale));
            }
        }

        return $number < 20
            ? self::EN_ONES[$number]
            : rtrim(self::EN_TENS[intdiv($number, 10)] . '-' . self::EN_ONES[$number % 10], '-');
    }
}
