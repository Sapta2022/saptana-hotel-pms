<?php

namespace App\Support;

class Money
{
    public static function inr(float|int|string|null $n, int $decimals = 2): string
    {
        $n = (float) $n;
        $neg = $n < 0;
        [$int, $dec] = explode('.', number_format(abs($n), $decimals, '.', ''));
        $last3 = substr($int, -3);
        $rest = substr($int, 0, -3);
        if ($rest !== '') {
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $int = $rest.','.$last3;
        }

        return ($neg ? '-' : '').'₹'.$int.($decimals ? '.'.$dec : '');
    }

    /** "Rupees Twelve Thousand Five Hundred and Fifty Paise Only" (Indian numbering). */
    public static function inWords(float $amount): string
    {
        $rupees = (int) floor($amount);
        $paise = (int) round(($amount - $rupees) * 100);
        $w = 'Rupees '.self::words($rupees);
        if ($paise) {
            $w .= ' and '.self::words($paise).' Paise';
        }

        return $w.' Only';
    }

    private static function words(int $n): string
    {
        if ($n === 0) {
            return 'Zero';
        }
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        $two = fn (int $x) => $x < 20 ? $ones[$x] : trim($tens[intdiv($x, 10)].' '.$ones[$x % 10]);
        $three = fn (int $x) => trim(($x >= 100 ? $ones[intdiv($x, 100)].' Hundred ' : '').$two($x % 100));

        $parts = [];
        foreach ([[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand']] as [$div, $label]) {
            if ($n >= $div) {
                $parts[] = $two(intdiv($n, $div)).' '.$label;
                $n %= $div;
            }
        }
        if ($n > 0) {
            $parts[] = $three($n);
        }

        return trim(implode(' ', $parts));
    }
}
