<?php

namespace App\Support;

/**
 * Turns a series into SVG geometry so charts render server-side with no JavaScript.
 * Output is plain numbers; the Blade view draws them.
 */
final class SvgChart
{
    public const WIDTH = 720;

    public const HEIGHT = 220;

    private const PAD_LEFT = 52;

    private const PAD_RIGHT = 12;

    private const PAD_TOP = 12;

    private const PAD_BOTTOM = 28;

    /**
     * @param  list<array{label:string,value:float|int|null}>  $series
     * @return array{width:int,height:int,bars:list<array{x:float,y:float,w:float,h:float,label:string,value:float}>,ticks:list<array{y:float,label:string}>,xlabels:list<array{x:float,label:string}>,max:float,empty:bool}
     */
    public static function bars(array $series): array
    {
        $max = self::niceMax(max(array_map(fn ($p) => (float) $p['value'], $series) ?: [0]));
        $plotW = self::WIDTH - self::PAD_LEFT - self::PAD_RIGHT;
        $plotH = self::HEIGHT - self::PAD_TOP - self::PAD_BOTTOM;
        $n = max(1, count($series));
        $slot = $plotW / $n;
        $barW = max(1.0, $slot * 0.7);

        $bars = [];
        foreach ($series as $i => $point) {
            $value = (float) $point['value'];
            $h = $max > 0 ? $value / $max * $plotH : 0.0;
            $bars[] = [
                'x' => round(self::PAD_LEFT + $i * $slot + ($slot - $barW) / 2, 2),
                'y' => round(self::PAD_TOP + $plotH - $h, 2),
                'w' => round($barW, 2),
                'h' => round($h, 2),
                'label' => $point['label'],
                'value' => $value,
            ];
        }

        return [
            'width' => self::WIDTH,
            'height' => self::HEIGHT,
            'bars' => $bars,
            'ticks' => self::ticks($max, $plotH, fn (float $v) => '$'.rtrim(rtrim(number_format($v, $max < 1 ? 3 : 2, '.', ''), '0'), '.')),
            'xlabels' => self::xLabels($series, $slot),
            'max' => $max,
            'empty' => array_sum(array_column($bars, 'value')) <= 0,
        ];
    }

    /**
     * A line over a fixed scale. Null values break the line instead of dropping to zero.
     *
     * @param  list<array{label:string,value:float|int|null}>  $series
     * @return array{width:int,height:int,segments:list<string>,dots:list<array{x:float,y:float,label:string,value:float}>,ticks:list<array{y:float,label:string}>,xlabels:list<array{x:float,label:string}>,empty:bool}
     */
    public static function line(array $series, float $min, float $max): array
    {
        $plotW = self::WIDTH - self::PAD_LEFT - self::PAD_RIGHT;
        $plotH = self::HEIGHT - self::PAD_TOP - self::PAD_BOTTOM;
        $n = max(1, count($series));
        $slot = $plotW / $n;

        $segments = [];
        $current = [];
        $dots = [];

        foreach ($series as $i => $point) {
            if ($point['value'] === null) {
                if ($current !== []) {
                    $segments[] = implode(' ', $current);
                    $current = [];
                }

                continue;
            }

            $x = round(self::PAD_LEFT + $i * $slot + $slot / 2, 2);
            $y = round(self::PAD_TOP + $plotH - (($point['value'] - $min) / ($max - $min)) * $plotH, 2);
            $current[] = "{$x},{$y}";
            $dots[] = ['x' => $x, 'y' => $y, 'label' => $point['label'], 'value' => (float) $point['value']];
        }

        if ($current !== []) {
            $segments[] = implode(' ', $current);
        }

        return [
            'width' => self::WIDTH,
            'height' => self::HEIGHT,
            'segments' => $segments,
            'dots' => $dots,
            'ticks' => self::ticks($max, $plotH, fn (float $v) => number_format($v, 0).'%', $min),
            'xlabels' => self::xLabels($series, $slot),
            'empty' => $dots === [],
        ];
    }

    /** Round a maximum up to 1, 2, 2.5, 5 or 10 times a power of ten so axis ticks read cleanly. */
    public static function niceMax(float $value): float
    {
        if ($value <= 0) {
            return 0.0;
        }

        $power = 10 ** floor(log10($value));

        foreach ([1, 2, 2.5, 5, 10] as $step) {
            if ($value <= $step * $power) {
                return (float) ($step * $power);
            }
        }

        return (float) (10 * $power);
    }

    /** @return list<array{y:float,label:string}> */
    private static function ticks(float $max, float $plotH, callable $format, float $min = 0.0): array
    {
        $ticks = [];

        for ($i = 0; $i <= 4; $i++) {
            $value = $min + ($max - $min) * $i / 4;
            $ticks[] = ['y' => round(self::PAD_TOP + $plotH - $plotH * $i / 4, 2), 'label' => $format($value)];
        }

        return $ticks;
    }

    /** @return list<array{x:float,label:string}> */
    private static function xLabels(array $series, float $slot): array
    {
        $count = count($series);
        $every = max(1, (int) ceil($count / 8));
        $labels = [];

        foreach ($series as $i => $point) {
            if ($i % $every === 0 || $i === $count - 1 && $count > 1 && ($count - 1) % $every >= $every / 2) {
                $labels[] = ['x' => round(self::PAD_LEFT + $i * $slot + $slot / 2, 2), 'label' => date('j M', strtotime($point['label']))];
            }
        }

        return $labels;
    }
}
