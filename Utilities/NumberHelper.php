<?php

declare(strict_types=1);

/** Exact base-10 arithmetic with bounded string operands. Floats are rejected. */
final class NumberHelper
{
    private const MAX_DIGITS = 256;
    private const MAX_SCALE = 128;

    /** @return array{int,string,int} sign, unsigned integer digits, scale */
    private static function parts(mixed $value): array
    {
        if (!is_int($value) && !is_string($value)) { throw new InvalidArgumentException('Use integer or exact decimal string.'); }
        $s = (string)$value;
        if (strlen($s) > self::MAX_DIGITS + 2 || !preg_match('/\A([+-]?)([0-9]+)(?:\.([0-9]+))?\z/', $s, $m)) {
            throw new InvalidArgumentException('Invalid decimal representation.');
        }
        $fraction = $m[3] ?? '';
        if (strlen($m[2].$fraction) > self::MAX_DIGITS || strlen($fraction) > self::MAX_SCALE) { throw new InvalidArgumentException('Decimal exceeds digit/scale limit.'); }
        $digits = self::trimDigits($m[2].$fraction);
        return [$digits === '0' ? 1 : ($m[1] === '-' ? -1 : 1), $digits, strlen($fraction)];
    }

    private static function trimDigits(string $s): string { return ltrim($s,'0') ?: '0'; }
    private static function render(int $sign, string $digits, int $scale): string
    {
        $digits = self::trimDigits($digits);
        $digits = str_pad($digits,$scale+1,'0',STR_PAD_LEFT);
        if (strlen($digits)>self::MAX_DIGITS || $scale>self::MAX_SCALE) { throw new OverflowException('Decimal result exceeds digit/scale limit.'); }
        $body = $scale ? substr($digits,0,-$scale).'.'.substr($digits,-$scale) : $digits;
        return ($sign < 0 && self::trimDigits($digits) !== '0' ? '-' : '').$body;
    }
    public static function normalize(mixed $value): string { return self::render(...self::parts($value)); }
    private static function cmp(string $a,string $b): int
    {
        $a=self::trimDigits($a); $b=self::trimDigits($b);
        return (strlen($a)<=>strlen($b)) ?: (strcmp($a,$b)<=>0);
    }
    private static function plus(string $a,string $b): string
    {
        $i=strlen($a)-1; $j=strlen($b)-1; $carry=0; $out='';
        while ($i>=0 || $j>=0 || $carry) {
            $n=$carry+($i>=0?(int)$a[$i--]:0)+($j>=0?(int)$b[$j--]:0);
            $out.=($n%10); $carry=intdiv($n,10);
        }
        return self::trimDigits(strrev($out));
    }
    /** a >= b */
    private static function minus(string $a,string $b): string
    {
        $i=strlen($a)-1; $j=strlen($b)-1; $borrow=0; $out='';
        while ($i>=0) {
            $n=(int)$a[$i--]-$borrow-($j>=0?(int)$b[$j--]:0);
            $borrow=$n<0?1:0; $out.=($n+10*$borrow);
        }
        return self::trimDigits(strrev($out));
    }
    private static function align(mixed $a,mixed $b): array
    {
        [$sa,$da,$pa]=self::parts($a); [$sb,$db,$pb]=self::parts($b); $scale=max($pa,$pb);
        return [$sa,self::trimDigits($da.str_repeat('0',$scale-$pa)),$sb,self::trimDigits($db.str_repeat('0',$scale-$pb)),$scale];
    }
    public static function compare(mixed $a,mixed $b): int
    {
        [$sa,$da,$sb,$db]=self::align($a,$b);
        return $sa!==$sb ? $sa<=>$sb : $sa*self::cmp($da,$db);
    }
    public static function add(mixed $a,mixed $b): string
    {
        [$sa,$da,$sb,$db,$scale]=self::align($a,$b);
        if ($sa===$sb) { return self::render($sa,self::plus($da,$db),$scale); }
        return self::cmp($da,$db)>=0 ? self::render($sa,self::minus($da,$db),$scale) : self::render($sb,self::minus($db,$da),$scale);
    }
    public static function subtract(mixed $a,mixed $b): string
    {
        [$s,$d,$p]=self::parts($b); return self::add($a,self::render(-$s,$d,$p));
    }
    public static function multiply(mixed $a,mixed $b): string
    {
        [$sa,$da,$pa]=self::parts($a); [$sb,$db,$pb]=self::parts($b);
        $n=strlen($da); $m=strlen($db); $result=array_fill(0,$n+$m,0);
        for ($i=$n-1;$i>=0;--$i) {
            for ($j=$m-1;$j>=0;--$j) {
                $k=$i+$j+1; $v=$result[$k]+(int)$da[$i]*(int)$db[$j];
                $result[$k]=$v%10; $result[$k-1]+=intdiv($v,10);
            }
        }
        return self::render($sa*$sb,implode('',$result),$pa+$pb);
    }
    /** HALF_UP = ties away from zero; HALF_EVEN = bankers rounding; DOWN = toward zero. */
    public static function round(mixed $value,int $scale=0,string $mode='HALF_UP'): string
    {
        if ($scale<0 || $scale>self::MAX_SCALE || !in_array($mode,['HALF_UP','HALF_EVEN','DOWN'],true)) { throw new InvalidArgumentException('Invalid rounding options.'); }
        [$sign,$digits,$old]=self::parts($value);
        if ($old<=$scale) { return self::render($sign,$digits.str_repeat('0',$scale-$old),$scale); }
        $digits=str_pad($digits,$old+1,'0',STR_PAD_LEFT); $drop=$old-$scale;
        $kept=substr($digits,0,-$drop); $discarded=substr($digits,-$drop);
        $first=(int)$discarded[0]; $rest=self::trimDigits(substr($discarded,1))!=='0';
        $increment=$mode!=='DOWN' && ($first>5 || ($first===5 && ($rest || $mode==='HALF_UP' || ((int)substr($kept,-1))%2===1)));
        return self::render($sign,$increment?self::plus($kept,'1'):$kept,$scale);
    }
    public static function format(mixed $value,?int $scale=null,string $decimalSeparator=',',string $groupSeparator='.',string $mode='HALF_UP'): string
    {
        if (!in_array($decimalSeparator,['.',','],true) || !in_array($groupSeparator,['','.',',',' '],true) || $decimalSeparator===$groupSeparator) { throw new InvalidArgumentException('Invalid separators.'); }
        $s=$scale===null?self::normalize($value):self::round($value,$scale,$mode);
        $negative=str_starts_with($s,'-'); [$whole,$fraction]=array_pad(explode('.',ltrim($s,'-'),2),2,null);
        if ($groupSeparator !== '') {
            $whole = implode($groupSeparator, array_reverse(array_map('strrev', str_split(strrev($whole), 3))));
        }
        return ($negative?'-':'').$whole.($fraction===null?'':$decimalSeparator.$fraction);
    }
    public static function terbilang(mixed $value): string
    {
        $s=self::normalize($value); $negative=str_starts_with($s,'-'); [$whole,$fraction]=array_pad(explode('.',ltrim($s,'-'),2),2,null);
        $units=['','ribu','juta','miliar','triliun','kuadriliun','kuintiliun','sekstiliun'];
        if (strlen($whole)>count($units)*3) { throw new InvalidArgumentException('Terbilang supports up to 24 integer digits.'); }
        $chunks=array_reverse(array_map('strrev',str_split(strrev($whole),3))); $out=[];
        foreach ($chunks as $i=>$chunk) {
            $n=(int)$chunk; $power=count($chunks)-$i-1;
            if ($n) { $out[]=$power===1&&$n===1?'seribu':self::smallWords($n).($power?' '.$units[$power]:''); }
        }
        $text=$out?implode(' ',$out):'nol';
        if ($fraction!==null) { $text.=' koma '.implode(' ',array_map(fn($d)=>self::smallWords((int)$d),str_split($fraction))); }
        return ($negative?'minus ':'').$text;
    }
    private static function smallWords(int $n): string
    {
        $a=['nol','satu','dua','tiga','empat','lima','enam','tujuh','delapan','sembilan','sepuluh','sebelas'];
        if ($n<12) { return $a[$n]; }
        if ($n<20) { return $a[$n-10].' belas'; }
        $base=$n<100?10:100; $q=intdiv($n,$base); $r=$n%$base;
        return ($base===100&&$q===1?'seratus':self::smallWords($q).($base===10?' puluh':' ratus')).($r?' '.self::smallWords($r):'');
    }
}
