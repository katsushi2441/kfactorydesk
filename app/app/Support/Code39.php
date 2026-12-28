<?php

namespace App\Support;

/** CODE39 のバーコードを SVG で作る（ラベル・看板・棚番の印刷用）。使える字は 0-9 A-Z と - . 空白 $ / + % */
class Code39
{
    private const MAP = [
        '0' => 'nnnwwnwnn', '1' => 'wnnwnnnnw', '2' => 'nnwwnnnnw', '3' => 'wnwwnnnnn', '4' => 'nnnwwnnnw', '5' => 'wnnwwnnnn', '6' => 'nnwwwnnnn', '7' => 'nnnwnnwnw',
        '8' => 'wnnwnnwnn', '9' => 'nnwwnnwnn', 'A' => 'wnnnnwnnw', 'B' => 'nnwnnwnnw', 'C' => 'wnwnnwnnn', 'D' => 'nnnnwwnnw', 'E' => 'wnnnwwnnn', 'F' => 'nnwnwwnnn',
        'G' => 'nnnnnwwnw', 'H' => 'wnnnnwwnn', 'I' => 'nnwnnwwnn', 'J' => 'nnnnwwwnn', 'K' => 'wnnnnnnww', 'L' => 'nnwnnnnww', 'M' => 'wnwnnnnwn', 'N' => 'nnnnwnnww',
        'O' => 'wnnnwnnwn', 'P' => 'nnwnwnnwn', 'Q' => 'nnnnnnwww', 'R' => 'wnnnnnwwn', 'S' => 'nnwnnnwwn', 'T' => 'nnnnwnwwn', 'U' => 'wwnnnnnnw', 'V' => 'nwwnnnnnw',
        'W' => 'wwwnnnnnn', 'X' => 'nwnnwnnnw', 'Y' => 'wwnnwnnnn', 'Z' => 'nwwnwnnnn', '-' => 'nwnnnnwnw', '.' => 'wwnnnnwnn', ' ' => 'nwwnnnwnn', '$' => 'nwnwnwnnn',
        '/' => 'nwnwnnnwn', '+' => 'nwnnnwnwn', '%' => 'nnnwnwnwn', '*' => 'nwnnwnwnn',
    ];

    public static function valid(string $code): bool
    {
        return $code !== '' && preg_match('/^[0-9A-Z\-. $\/+%]+$/', $code) === 1;
    }

    /** @param int $height 高さ（px） @param float $unit 細い線の幅（px）。太い線は 2.5 倍 */
    public static function svg(string $code, int $height = 56, float $unit = 1.6): string
    {
        $code = strtoupper($code);
        if (! self::valid($code)) {
            return '';
        }
        $x = $unit * 10;   // 左の余白（静かな区域）
        $rects = '';
        foreach (str_split('*'.$code.'*') as $ch) {
            foreach (str_split(self::MAP[$ch]) as $i => $w) {
                $wd = $w === 'w' ? $unit * 2.5 : $unit;
                if ($i % 2 === 0) {
                    $rects .= sprintf('<rect x="%.2f" y="0" width="%.2f" height="%d"/>', $x, $wd, $height);
                }
                $x += $wd;
            }
            $x += $unit;   // 字と字の間
        }
        $w = $x + $unit * 9;
        return sprintf('<svg xmlns="http://www.w3.org/2000/svg" width="%.1f" height="%d" viewBox="0 0 %.1f %d" role="img" aria-label="%s"><rect width="100%%" height="100%%" fill="#fff"/><g fill="#000">%s</g></svg>',
            $w, $height, $w, $height, htmlspecialchars($code, ENT_QUOTES), $rects);
    }
}
